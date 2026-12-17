<?php
# Return future fixtures given seriesid

namespace TennisApp\Action;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ApiGetFixtures
{
    private $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function __invoke(Request $request, Response $response, array $args): Response
    {
        $seriesId = (int)$args['seriesid'];
        $m = $this->container->get('Model');
        if (is_string($error = $m->checkUserAccessSeries($seriesId))) {
            $response->getBody()->write(json_encode($error));
            return $response->withStatus(401);
        }
        $s = $m->getSeries($seriesId);
        $fixtures = [];
        $canManage = !$m->checkOwnerAccess($seriesId);
        foreach ([$s->nextFixture(), $s->latestFixture()] as $id) {
            $f = $m->getFixture($id);
            $data = $f->getBasicFixtureData();
            if ($canManage) {
                $data['noticeDue'] = (bool)$s->getBasicSeriesData()['AutoEmail']
                    && new \DateTimeImmutable() >= $f->invitationTime();
                $data['autoEmail'] = (bool)$s->getBasicSeriesData()['AutoEmail'];
                $data['pendingNotices'] = $data['Skipped'] ? count($f->pendingSkipRecipients()) : 0;
                $data['recordedBookings'] = array_merge($f->getBookings('Booked'), $f->getBookings('Cancel'),
                    $f->getBookings('Cancelled'));
            }
            $fixtures[] = $data;
        }
        $response->getBody()->write(json_encode($fixtures));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
