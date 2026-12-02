<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController extends AbstractController
{
    #[Route('/health', name: 'app_health', methods: ['GET'], stateless: true)]
    public function __invoke(Connection $connection, LoggerInterface $logger): JsonResponse
    {
        try {
            $connection->executeQuery('SELECT 1');
        } catch (DbalException $dbalException) {
            $logger->error('Health check: the database is unreachable.', ['exception' => $dbalException]);

            return $this->status('error', JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->status('ok', JsonResponse::HTTP_OK);
    }

    private function status(string $status, int $code): JsonResponse
    {
        $response = new JsonResponse(['status' => $status], $code);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
