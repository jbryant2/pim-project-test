<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly CategoryRepository $categoryRepository,
    ) {
    }

    #[Route('/', name: 'admin_dashboard')]
    #[Route('/admin', name: 'admin_home')]
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'status_counts' => $this->productRepository->countByStatus(),
            'category_count' => count($this->categoryRepository->findAll()),
            'recent_products' => $this->productRepository->findPaginated(1, 5)['items'],
        ]);
    }
}
