<?php

namespace TennisApp\Action;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ApiGetBookingTransferTargets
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
        $targets = array_values(array_filter(
            $fixture->getFixtureNonBookers('Booked'),
            fn($player) => (int)$player['Userid'] !== $sourceId
        ));
        $response->getBody()->write(json_encode($targets));
        return $response;
    }
}
