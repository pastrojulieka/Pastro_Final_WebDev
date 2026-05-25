<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[Route('/api/auth')]
class ApiAuthController extends AbstractController
{
    #[Route('/google', name: 'api_auth_google', methods: ['POST'])]
    public function googleAuth(
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        JWTTokenManagerInterface $jwtManager,
        UserPasswordHasherInterface $passwordHasher,
        HttpClientInterface $httpClient,
        #[Autowire('%env(FIREBASE_PROJECT_ID)%')] string $firebaseProjectId
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);

        if (!$data || !isset($data['firebase_token'], $data['email'])) {
            return new JsonResponse([
                'success' => false,
                'message' => 'firebase_token and email are required'
            ], 400);
        }

        $firebaseToken = $data['firebase_token'];
        $email = $data['email'];
        $name = $data['name'] ?? null;

        // Verify the Firebase ID token using Google's public keys
        $verifiedPayload = $this->verifyFirebaseToken($firebaseToken, $firebaseProjectId, $httpClient);

        if (!$verifiedPayload) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Invalid or expired Firebase token'
            ], 401);
        }

        // Ensure token email matches claimed email
        if (($verifiedPayload['email'] ?? '') !== $email) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Token email does not match provided email'
            ], 401);
        }

        // Find or create the user
        $user = $userRepository->findOneBy(['email' => $email]);

        if (!$user) {
            $user = new User();
            $user->setEmail($email);
            $user->setRoles(['ROLE_USER']);
            $user->setIsVerified(true);
            $user->setVerificationToken(null);

            // Set a random password — user will only log in via Google
            $randomPassword = bin2hex(random_bytes(16));
            $hashedPassword = $passwordHasher->hashPassword($user, $randomPassword);
            $user->setPassword($hashedPassword);

            $entityManager->persist($user);
            $entityManager->flush();
        } else {
            // Existing user — ensure they are verified
            if (!$user->isVerified()) {
                $user->setIsVerified(true);
                $user->setVerificationToken(null);
                $entityManager->flush();
            }
        }

        $jwt = $jwtManager->create($user);

        return new JsonResponse([
            'token' => $jwt,
            'user' => [
                'email' => $user->getEmail(),
                'roles' => $user->getRoles(),
                'verified' => $user->isVerified(),
            ],
        ]);
    }

    private function verifyFirebaseToken(string $idToken, string $projectId, HttpClientInterface $httpClient): ?array
    {
        try {
            // Decode header to get key ID (kid)
            $parts = explode('.', $idToken);
            if (count($parts) !== 3) {
                return null;
            }

            $header = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
            $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);

            if (!$header || !$payload) {
                return null;
            }

            // Basic payload validation
            $now = time();
            if (($payload['exp'] ?? 0) < $now) {
                return null; // Token expired
            }
            if (($payload['iat'] ?? 0) > $now + 300) {
                return null; // Issued in future
            }
            if (($payload['aud'] ?? '') !== $projectId) {
                return null; // Wrong audience
            }
            if (($payload['iss'] ?? '') !== "https://securetoken.google.com/{$projectId}") {
                return null; // Wrong issuer
            }

            // Fetch Google's public certificates
            $response = $httpClient->request('GET', 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com');
            $certs = $response->toArray();

            $kid = $header['kid'] ?? null;
            if (!$kid || !isset($certs[$kid])) {
                return null; // Unknown key ID
            }

            // Verify signature using the public certificate
            $pubKey = openssl_pkey_get_public($certs[$kid]);
            if (!$pubKey) {
                return null;
            }

            $signingInput = $parts[0] . '.' . $parts[1];
            $signature = base64_decode(strtr($parts[2], '-_', '+/'));

            $valid = openssl_verify($signingInput, $signature, $pubKey, OPENSSL_ALGO_SHA256);

            if ($valid !== 1) {
                return null;
            }

            return $payload;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
