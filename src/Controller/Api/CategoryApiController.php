<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Service\SlugGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/categories', name: 'api_category_')]
class CategoryApiController extends AbstractController
{
    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
        private readonly SlugGenerator $slugGenerator,
    ) {
    }

    /**
     * GET /api/categories
     * Returns the full category tree.
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $roots = $this->categoryRepository->findFullTree();

        return $this->json([
            'data' => array_map($this->serializeCategory(...), $roots),
        ]);
    }

    /**
     * GET /api/categories/{id}
     */
    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Category $category): JsonResponse
    {
        return $this->json(['data' => $this->serializeCategory($category)]);
    }

    /**
     * POST /api/categories
     *
     * Body (JSON): name*, description, position, parent_id
     */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = $this->decodeJsonBody($request);
        if ($data === null) {
            return $this->json(['error' => 'Invalid JSON body.'], Response::HTTP_BAD_REQUEST);
        }

        $category = new Category();
        $this->hydrateCategory($category, $data);

        $violations = $this->validator->validate($category);
        if (count($violations) > 0) {
            return $this->validationErrorResponse($violations);
        }

        $this->generateUniqueSlug($category);
        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $this->json(['data' => $this->serializeCategory($category)], Response::HTTP_CREATED);
    }

    /**
     * PUT /api/categories/{id}
     */
    #[Route('/{id}', name: 'update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(Request $request, Category $category): JsonResponse
    {
        $data = $this->decodeJsonBody($request);
        if ($data === null) {
            return $this->json(['error' => 'Invalid JSON body.'], Response::HTTP_BAD_REQUEST);
        }

        $this->hydrateCategory($category, $data);

        $violations = $this->validator->validate($category);
        if (count($violations) > 0) {
            return $this->validationErrorResponse($violations);
        }

        $this->generateUniqueSlug($category);
        $category->setUpdatedAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        return $this->json(['data' => $this->serializeCategory($category)]);
    }

    /**
     * DELETE /api/categories/{id}
     */
    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Category $category): JsonResponse
    {
        if ($category->getProducts()->count() > 0) {
            return $this->json(
                ['error' => 'Cannot delete a category that has products assigned to it.'],
                Response::HTTP_CONFLICT
            );
        }

        $this->entityManager->remove($category);
        $this->entityManager->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCategory(Category $category, bool $includeChildren = true): array
    {
        $data = [
            'id' => $category->getId(),
            'name' => $category->getName(),
            'slug' => $category->getSlug(),
            'description' => $category->getDescription(),
            'position' => $category->getPosition(),
            'parent_id' => $category->getParent()?->getId(),
            'product_count' => $category->getProducts()->count(),
            'created_at' => $category->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];

        if ($includeChildren) {
            $data['children'] = array_map(
                fn(Category $child) => $this->serializeCategory($child, false),
                $category->getChildren()->toArray()
            );
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydrateCategory(Category $category, array $data): void
    {
        if (array_key_exists('name', $data)) {
            $category->setName((string) $data['name']);
        }

        if (array_key_exists('description', $data)) {
            $category->setDescription($data['description'] !== '' ? (string) $data['description'] : null);
        }

        if (array_key_exists('position', $data)) {
            $category->setPosition((int) $data['position']);
        }

        if (array_key_exists('parent_id', $data)) {
            $parent = $data['parent_id'] !== null
                ? $this->categoryRepository->find((int) $data['parent_id'])
                : null;
            $category->setParent($parent);
        }
    }

    private function generateUniqueSlug(Category $category): void
    {
        $base = $this->slugGenerator->generate($category->getName());
        $slug = $base;
        $i = 1;

        while ($this->categoryRepository->isSlugTaken($slug, $category->getId())) {
            $slug = $base.'-'.$i;
            ++$i;
        }

        $category->setSlug($slug);
    }

    /**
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
