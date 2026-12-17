<?php

namespace TennisApp\Action;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ApiPutFixtureSkipped
{
    public function __construct(private ContainerInterface $container) {}

    public function __invoke(Request $request, Response $response, array $args): Response
    {
        $id = (int)$args['fixtureid'];
        $m = $this->container->get('Model');
        $response = $response->withHeader('Content-Type', 'application/json');
        if ($error = $m->checkOwnerAccessFixture($id)) {
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(403);
        }
        $data = $request->getParsedBody();
        if (!is_bool($data['skipped'] ?? null) || !is_bool($data['expectedSkipped'] ?? null)
            || !is_bool($data['notifyNow'] ?? null)
            || !is_string($data['reason'] ?? null) || mb_strlen($data['reason']) > 160) {
            $response->getBody()->write(json_encode('Invalid fixture status or reason.'));
            return $response->withStatus(400);
        }

        return $m->db->withFixtureLock($id, function () use ($m, $id, $data, $response) {
            $f = $m->getFixture($id);
            if ($f->getBasicFixtureData()['Skipped'] !== $data['expectedSkipped']) {
                $response->getBody()->write(json_encode('The fixture status has changed. Review it before trying again.'));
                return $response->withStatus(409);
            }
            $f->setSkipped($data['skipped'], trim($data['reason']));
            if ($data['skipped']) {
                $auto = $m->getSeries($f->getSeriesid())->getBasicSeriesData()['AutoEmail'];
                if ($data['notifyNow'] || ($auto && new \DateTimeImmutable() >= $f->invitationTime())) {
                    try {
                        $m->getAutomate()->sendSkipNotices($m, $f);
                    } catch (\PHPMailer\PHPMailer\Exception $e) {
                        $response->getBody()->write(json_encode('Fixture skipped. Email delivery was interrupted. Use “Send remaining notices” to retry.'));
                        return $response->withStatus(503);
                    }
                }
            }
            return $response->withStatus(204);
        });
    }
}
