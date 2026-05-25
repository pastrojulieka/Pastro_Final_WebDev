<?php

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\Stock;
use App\Service\MercurePublisher;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Psr\Log\LoggerInterface;

/**
 * Publishes Mercure real-time events after Product, Stock, and Order mutations.
 * Registered via doctrine.event_listener tags in config/services.yaml.
 */
final class MercurePublishSubscriber
{
    public function __construct(
        private MercurePublisher $publisher,
        private LoggerInterface $logger,
    ) {}

    public function postPersist(PostPersistEventArgs $args): void
    {
        $this->handleEvent($args->getObject(), 'created');
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $this->handleEvent($args->getObject(), 'updated');
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $this->handleEvent($args->getObject(), 'deleted');
    }

    private function handleEvent(object $entity, string $action): void
    {
        try {
            if ($entity instanceof Product) {
                $this->publisher->publishProductUpdate([
                    'id'          => $entity->getId(),
                    'name'        => $entity->getName(),
                    'description' => $entity->getDescription(),
                    'price'       => $entity->getPrice(),
                    'image'       => $entity->getImage(),
                    'material'    => $entity->getMaterial(),
                    'color'       => $entity->getColor(),
                    'quantity'    => $entity->getQuantity(),
                    'categories'  => $entity->getCategories()->map(
                        fn($c) => ['id' => $c->getId(), 'name' => $c->getName()]
                    )->toArray(),
                ], $action);
            } elseif ($entity instanceof Stock) {
                $this->publisher->publishStockUpdate([
                    'id'       => $entity->getId(),
                    'quantity' => $entity->getQuantity(),
                    'status'   => $entity->getStatus(),
                    'product'  => [
                        'id'    => $entity->getProduct()?->getId(),
                        'name'  => $entity->getProduct()?->getName(),
                        'price' => $entity->getProduct()?->getPrice(),
                    ],
                ], $action);
            } elseif ($entity instanceof Order) {
                $userId = $entity->getCreatedBy()?->getId() ?? 0;
                $this->publisher->publishOrderUpdate(
                    $userId,
                    [
                        'id'            => $entity->getId(),
                        'customer_name' => $entity->getCustomerName(),
                        'product_name'  => $entity->getProductName(),
                        'material'      => $entity->getMaterial(),
                        'color'         => $entity->getColor(),
                        'quantity'      => $entity->getQuantity(),
                        'price'         => $entity->getPrice(),
                        'total_amount'  => $entity->getTotalAmount(),
                        'status'        => 'active',
                        'date'          => $entity->getDate()?->format('c'),
                        'delivery_date' => $entity->getDeliveryDate()?->format('c'),
                    ],
                    $action
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('Mercure publish failed: ' . $e->getMessage(), [
                'entity' => get_class($entity),
                'action' => $action,
                'exception' => $e,
            ]);
        }
    }
}
