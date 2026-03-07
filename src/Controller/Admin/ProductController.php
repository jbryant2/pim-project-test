<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Form\CsvImportType;
use App\Form\ProductType;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\ProductExportService;
use App\Service\ProductImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/products', name: 'admin_product_')]
class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductImportService $importService,
        private readonly ProductExportService $exportService,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $filters = array_filter([
            'status' => $request->query->get('status'),
            'category' => $request->query->getInt('category') ?: null,
            'search' => $request->query->get('search'),
        ]);

        $paginated = $this->productRepository->findPaginated($page, 25, $filters);
        $statusCounts = $this->productRepository->countByStatus();

        return $this->render('admin/product/index.html.twig', [
            'products' => $paginated['items'],
            'total' => $paginated['total'],
            'page' => $paginated['page'],
            'pages' => $paginated['pages'],
            'filters' => $filters,
            'status_counts' => $statusCounts,
            'categories' => $this->categoryRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $product = new Product();
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($product);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('Product "%s" created.', $product->getName()));

            return $this->redirectToRoute('admin_product_index');
        }

        return $this->render('admin/product/form.html.twig', [
            'form' => $form,
            'product' => $product,
            'page_title' => 'New Product',
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Product $product): Response
    {
        return $this->render('admin/product/show.html.twig', [
            'product' => $product,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Product $product): Response
    {
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('Product "%s" updated.', $product->getName()));

            return $this->redirectToRoute('admin_product_show', ['id' => $product->getId()]);
        }

        return $this->render('admin/product/form.html.twig', [
            'form' => $form,
            'product' => $product,
            'page_title' => sprintf('Edit: %s', $product->getName()),
        ]);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, Product $product): Response
    {
        if ($this->isCsrfTokenValid('delete_product_'.$product->getId(), $request->request->get('_token'))) {
            $this->entityManager->remove($product);
            $this->entityManager->flush();

            $this->addFlash('success', sprintf('Product "%s" deleted.', $product->getName()));
        }

        return $this->redirectToRoute('admin_product_index');
    }

    #[Route('/import/csv', name: 'import', methods: ['GET', 'POST'])]
    public function import(Request $request): Response
    {
        $form = $this->createForm(CsvImportType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var \Symfony\Component\HttpFoundation\File\UploadedFile $file */
            $file = $form->get('csvFile')->getData();

            try {
                $result = $this->importService->importFromFile($file->getPathname());

                if ($result->isFullSuccess()) {
                    $this->addFlash('success', sprintf('%d product(s) imported successfully.', $result->getSuccessCount()));
                } else {
                    $this->addFlash('info', sprintf(
                        '%d imported, %d error(s).',
                        $result->getSuccessCount(),
                        $result->getErrorCount()
                    ));
                }

                return $this->render('admin/import/result.html.twig', ['result' => $result]);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('admin/import/form.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/export/csv', name: 'export', methods: ['GET'])]
    public function export(Request $request): StreamedResponse
    {
        $filters = array_filter([
            'status' => $request->query->get('status'),
            'category' => $request->query->getInt('category') ?: null,
        ]);

        $filename = 'products_'.date('Y-m-d_His').'.csv';

        return new StreamedResponse(function () use ($filters) {
            echo $this->exportService->exportToCsvString($filters);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
        ]);
    }
}
