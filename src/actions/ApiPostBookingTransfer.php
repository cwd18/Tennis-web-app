<?php

namespace TennisApp\Action;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ApiPostBookingTransfer
{
    private $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function __invoke(Request $request, Response $response, array $args): Response
    {
        $fixtureId = (int)$args['fixtureid'];
        $sourceId = (int)$args['userid'];
        $model = $this->container->get('Model');
        $response = $response->withHeader('Content-Type', 'application/json');
        if (is_string($error = $model->checkOwnerAccessFixture($fixtureId))) {
            $response->getBody()->write(json_encode(['error' => $error]));
            return $response->withStatus(403);
        }
        $fixture = $model->getFixture($fixtureId);
        $body = $request->getParsedBody();
        if (!is_array($body) || !isset($body['targetId'], $body['bookings'])
            || !is_int($body['targetId']) || !is_array($body['bookings'])) {
            $response->getBody()->write(json_encode(['error' => 'A recipient and the current bookings are required.']));
            return $response->withStatus(400);
        }
        try {
            $count = $fixture->transferParticipantBookings($sourceId, $body['targetId'], $body['bookings']);
        } catch (\InvalidArgumentException $error) {
            $response->getBody()->write(json_encode(['error' => $error->getMessage()]));
            return $response->withStatus(409);
        }
        $response->getBody()->write(json_encode(['transferred' => $count]));
        return $response;
    }
}
