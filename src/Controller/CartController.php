<?php

namespace App\Controller;

use App\Entity\Product;
use App\Entity\Cart;
use App\Entity\CartItem;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class CartController extends AbstractController
{
    #[Route('/cart/add', name: 'app_cart_add', methods: ['POST'])]
    public function add(Request $request, EntityManagerInterface $em): Response
    {
        $data = json_decode($request->getContent(), true);
        $productId = $data['id'] ?? null;
        $qty = max(1, (int) ($data['qty'] ?? 1));

        if (!$productId) {
            return new JsonResponse(['success' => false, 'message' => 'Missing product id'], 400);
        }

        $product = $em->getRepository(Product::class)->find($productId);
        if (!$product) {
            return new JsonResponse(['success' => false, 'message' => 'Product not found'], 404);
        }

        $session = $request->getSession();

        // If user is authenticated, persist to DB cart
        $user = $this->getUser();
        if ($user) {
            $cart = $em->getRepository(Cart::class)->findOneBy(['user' => $user]);
            if (!$cart) {
                $cart = new Cart();
                $cart->setUser($user);
                $em->persist($cart);
            }

            // find existing item
            $existing = null;
            foreach ($cart->getItems() as $it) {
                if ($it->getProduct()->getId() === (int) $productId) {
                    $existing = $it;
                    break;
                }
            }

            if ($existing) {
                $existing->setQuantity($existing->getQuantity() + $qty);
            } else {
                $item = new CartItem();
                $item->setProduct($product);
                $item->setQuantity($qty);
                $cart->addItem($item);
                $em->persist($item);
            }

            $em->flush();

            $totalItems = $cart->getTotalItems();

            return new JsonResponse(['success' => true, 'totalItems' => $totalItems]);
        }

        // Guest: session cart
        $cart = $session->get('cart', []);

        if (isset($cart[$productId])) {
            $cart[$productId] += $qty;
        } else {
            $cart[$productId] = $qty;
        }

        $session->set('cart', $cart);

        $totalItems = array_sum($cart);

        return new JsonResponse(['success' => true, 'totalItems' => $totalItems]);
    }

    #[Route('/cart/count', name: 'app_cart_count', methods: ['GET'])]
    public function count(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        $total = 0;

        if ($user) {
            $cart = $em->getRepository(Cart::class)->findOneBy(['user' => $user]);
            if ($cart) {
                $total = $cart->getTotalItems();
            }
        } else {
            $session = $request->getSession();
            $sessionCart = $session->get('cart', []);
            $total = array_sum($sessionCart);
        }

        return new JsonResponse(['success' => true, 'totalItems' => $total]);
    }
}
