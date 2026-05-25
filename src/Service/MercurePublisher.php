<?php

namespace App\Service;

use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

class MercurePublisher
{
    public function __construct(
        private HubInterface $hub
    ) {}

    /**
     * Publish a product update event
     */
    public function publishProductUpdate(array $productData, string $action = 'updated'): void
    {
        $update = new Update(
            '/api/products',
            json_encode([
                'type' => 'product',
                'action' => $action,
                'data' => $productData,
                'timestamp' => (new \DateTime())->format('c'),
            ])
        );
        $this->hub->publish($update);
    }

    /**
     * Publish a stock update event
     */
    public function publishStockUpdate(array $stockData, string $action = 'updated'): void
    {
        $update = new Update(
            '/api/stocks',
            json_encode([
                'type' => 'stock',
                'action' => $action,
                'data' => $stockData,
                'timestamp' => (new \DateTime())->format('c'),
            ])
        );
        $this->hub->publish($update);
    }

    /**
     * Publish an order update event (private — requires auth)
     * Topic includes the user ID so only that user receives it
     */
    public function publishOrderUpdate(int $userId, array $orderData, string $action = 'updated'): void
    {
        // Private topic for the specific user (RN app)
        $update = new Update(
            "/api/users/{$userId}/orders",
            json_encode([
                'type' => 'order',
                'action' => $action,
                'data' => $orderData,
                'timestamp' => (new \DateTime())->format('c'),
            ]),
            true
        );
        $this->hub->publish($update);

        // Public topic for admin/staff web app
        $publicUpdate = new Update(
            '/api/orders',
            json_encode([
                'type' => 'order',
                'action' => $action,
                'data' => $orderData,
                'timestamp' => (new \DateTime())->format('c'),
            ])
        );
        $this->hub->publish($publicUpdate);
    }

    /**
     * Publish a profile update event (private — requires auth)
     */
    public function publishProfileUpdate(int $userId, array $profileData): void
    {
        $update = new Update(
            "/api/users/{$userId}/profile",
            json_encode([
                'type' => 'profile',
                'action' => 'updated',
                'data' => $profileData,
                'timestamp' => (new \DateTime())->format('c'),
            ]),
            true
        );
        $this->hub->publish($update);
    }
}
