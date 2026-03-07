<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Form\CategoryType;
use App\Repository\CategoryRepository;
use App\Service\SlugGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/categories', name: 'admin_category_')]
class CategoryController extends AbstractController
{
    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly SlugGenerator $slugGenerator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/category/index.html.twig', [
            'tree' => $this->categoryRepository->findFullTree(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->ensureUniqueSlug($category);
            $this->entityManager->persist($category);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('Category "%s" created.', $category->getName()));

            return $this->redirectToRoute('admin_category_index');
        }

        return $this->render('admin/category/form.html.twig', [
            'form' => $form,
            'category' => $category,
            'page_title' => 'New Category',
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Category $category): Response
    {
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->ensureUniqueSlug($category);
            $category->setUpdatedAt(new \DateTimeImmutable());
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('Category "%s" updated.', $category->getName()));

            return $this->redirectToRoute('admin_category_index');
        }

        return $this->render('admin/category/form.html.twig', [
            'form' => $form,
            'category' => $category,
            'page_title' => sprintf('Edit: %s', $category->getName()),
        ]);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, Category $category): Response
    {
        if ($this->isCsrfTokenValid('delete_category_'.$category->getId(), $request->request->get('_token'))) {
            if ($category->getProducts()->count() > 0) {
                $this->addFlash('error', 'Cannot delete a category that has products assigned to it.');

                return $this->redirectToRoute('admin_category_index');
            }

            $this->entityManager->remove($category);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('Category "%s" deleted.', $category->getName()));
        }

        return $this->redirectToRoute('admin_category_index');
    }

    /**
     * Generates a unique slug for the category, appending a numeric suffix if needed.
     */
    private function ensureUniqueSlug(Category $category): void
    {
        $baseSlug = $this->slugGenerator->generate($category->getName());
        $slug = $baseSlug;
        $counter = 1;

        while ($this->categoryRepository->isSlugTaken($slug, $category->getId())) {
            $slug = $baseSlug.'-'.$counter;
            ++$counter;
        }

        $category->setSlug($slug);
    }
}
