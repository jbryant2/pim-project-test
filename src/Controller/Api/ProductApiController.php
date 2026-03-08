<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/products', name: 'api_product_')]
class ProductApiController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * GET /api/products
     *
     * Query params:
     *   - page (int, default 1)
     *   - limit (int, default 25, max 100)
     *   - status (string)
     *   - category (int)
     *   - search (string)
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 25)));

        $filters = array_filter([
            'status' => $request->query->get('status'),
            'category' => $request->query->getInt('category') ?: null,
            'search' => $request->query->get('search'),
        ]);

        $result = $this->productRepository->findPaginated($page, $limit, $filters);

        return $this->json([
            'data' => array_map($this->serializeProduct(...), $result['items']),
            'meta' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'limit' => $limit,
            ],
        ]);
    }

    /**
     * GET /api/products/{id}
     */
    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Product $product): JsonResponse
    {
        return $this->json(['data' => $this->serializeProduct($product)]);
    }

    /**
     * POST /api/products
     *
     * Body (JSON):
     *   name*, sku*, description, price, stock, status, category_id, attributes{}
     */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = $this->decodeJsonBody($request);
        if ($data === null) {
            return $this->errorResponse('Invalid JSON body.', Response::HTTP_BAD_REQUEST);
        }

        $product = new Product();
        $this->hydrateProduct($product, $data);

        $violations = $this->validator->validate($product);
        if (count($violations) > 0) {
            return $this->validationErrorResponse($violations);
        }

        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $this->json(
            ['data' => $this->serializeProduct($product)],
            Response::HTTP_CREATED
        );
    }

    /**
     * PUT /api/products/{id}
     *
     * Full replacement of a product resource.
     */
    #[Route('/{id}', name: 'update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $this->decodeJsonBody($request);
        if ($data === null) {
            return $this->errorResponse('Invalid JSON body.', Response::HTTP_BAD_REQUEST);
        }

        $this->hydrateProduct($product, $data);

        $violations = $this->validator->validate($product);
        if (count($violations) > 0) {
            return $this->validationErrorResponse($violations);
        }

        $this->entityManager->flush();

        return $this->json(['data' => $this->serializeProduct($product)]);
    }

    /**
     * PATCH /api/products/{id}
     *
     * Partial update — only fields present in the body are modified.
     */
    #[Route('/{id}', name: 'patch', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function patch(Request $request, Product $product): JsonResponse
    {
        $data = $this->decodeJsonBody($request);
        if ($data === null) {
            return $this->errorResponse('Invalid JSON body.', Response::HTTP_BAD_REQUEST);
        }

        $this->hydrateProduct($product, $data, partial: true);

        $violations = $this->validator->validate($product);
        if (count($violations) > 0) {
            return $this->validationErrorResponse($violations);
        }

        $this->entityManager->flush();

        return $this->json(['data' => $this->serializeProduct($product)]);
    }

    /**
     * DELETE /api/products/{id}
     */
    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Product $product): JsonResponse
    {
        $this->entityManager->remove($product);
        $this->entityManager->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Map a product entity to a JSON-serialisable array.
     *
     * @return array<string, mixed>
     */
    private function serializeProduct(Product $product): array
    {
        return [
            'id' => $product->getId(),
            'name' => $product->getName(),
            'sku' => $product->getSku(),
            'description' => $product->getDescription(),
            'price' => $product->getPrice() !== null ? (float) $product->getPrice() : null,
            'stock' => $product->getStock(),
            'status' => $product->getStatus(),
            'attributes' => $product->getAttributes(),
            'category' => $product->getCategory() ? [
                'id' => $product->getCategory()->getId(),
                'name' => $product->getCategory()->getName(),
                'slug' => $product->getCategory()->getSlug(),
            ] : null,
            'created_at' => $product->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $product->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Apply data from the request body to a product entity.
     *
     * @param array<string, mixed> $data
     */
    private function hydrateProduct(Product $product, array $data, bool $partial = false): void
    {
        if (!$partial || array_key_exists('name', $data)) {
            $product->setName((string) ($data['name'] ?? ''));
        }

        if (!$partial || array_key_exists('sku', $data)) {
            $product->setSku((string) ($data['sku'] ?? ''));
        }

        if (!$partial || array_key_exists('description', $data)) {
            $product->setDescription($data['description'] ?? null);
        }

        if (!$partial || array_key_exists('price', $data)) {
            $product->setPrice(isset($data['price']) ? (float) $data['price'] : null);
        }

        if (!$partial || array_key_exists('stock', $data)) {
            $product->setStock((int) ($data['stock'] ?? 0));
        }

        if (!$partial || array_key_exists('status', $data)) {
            $status = $data['status'] ?? Product::STATUS_DRAFT;
            if (in_array($status, Product::STATUSES, true)) {
                $product->setStatus($status);
            }
        }

        if (!$partial || array_key_exists('attributes', $data)) {
            $product->setAttributes(is_array($data['attributes'] ?? null) ? $data['attributes'] : []);
        }

        if (!$partial || array_key_exists('category_id', $data)) {
            $categoryId = $data['category_id'] ?? null;
            $product->setCategory(
                $categoryId ? $this->categoryRepository->find((int) $categoryId) : null
            );
        }
    }

    /**
     * Decode a JSON request body into an associative array, or return null on failure.
     *
     * @return array<string, mixed>|null
     */
    private function decodeJsonBody(Request $request): ?array
    {
        $content = $request->getContent();
        if ($content === '') {
            return [];
        }

        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function errorResponse(string $message, int $status): JsonResponse
    {
        return $this->json(['error' => $message], $status);
    }

    private function validationErrorResponse(\Symfony\Component\Validator\ConstraintViolationListInterface $violations): JsonResponse
    {
        $errors = [];
        foreach ($violations as $violation) {
            $errors[] = [
                'field' => $violation->getPropertyPath(),
                'message' => $violation->getMessage(),
            ];
        }

        return $this->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
