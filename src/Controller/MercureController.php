<?php

namespace App\Controller;

use App\Entity\User;
use Firebase\JWT\JWT;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api')]
class MercureController extends AbstractController
{
    #[Route('/mercure-auth', name: 'mercure_auth', methods: ['GET'])]
    public function getMercureAuth(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->json(['error' => 'Unauthorized'], 401);
        }

        /** @var User $user */
        $userId = $user->getId();

        $subscriberKey = $_ENV['MERCURE_SUBSCRIBER_JWT_SECRET'] ?? $_ENV['MERCURE_JWT_SECRET'];

        $token = JWT::encode(
            [
                'mercure' => [
                    'subscribe' => [
                        "/api/users/{$userId}/orders",
                        "/api/users/{$userId}/profile",
                    ],
                ],
                'exp' => time() + 3600,
            ],
            $subscriberKey,
            'HS256'
        );

        return $this->json([
            'hub_url' => $_ENV['MERCURE_PUBLIC_URL'],
            'token' => $token,
            'topics' => [
                'public' => [
                    '/api/products',
                    '/api/stocks',
                ],
                'private' => [
                    "/api/users/{$userId}/orders",
                    "/api/users/{$userId}/profile",
                ],
            ],
        ]);
    }
}
