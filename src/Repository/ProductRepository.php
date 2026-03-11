<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    private const DEFAULT_PAGE_SIZE = 25;
    private const MAX_PAGE_SIZE = 100;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Paginated product listing with optional filters.
     *
     * @param array{status?: string, category?: int, search?: string} $filters
     * @return array{items: Product[], total: int, page: int, pages: int}
     */
    public function findPaginated(int $page = 1, int $pageSize = self::DEFAULT_PAGE_SIZE, array $filters = []): array
    {
        $pageSize = min($pageSize, self::MAX_PAGE_SIZE);

        $qb = $this->buildFilteredQuery($filters)
            ->orderBy('p.updatedAt', 'DESC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize);

        $paginator = new Paginator($qb, fetchJoinCollection: true);
        $total = count($paginator);

        return [
            'items' => iterator_to_array($paginator),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    /**
     * Find a product by its SKU (case-insensitive).
     */
    public function findBySku(string $sku): ?Product
    {
        return $this->createQueryBuilder('p')
            ->andWhere('UPPER(p.sku) = UPPER(:sku)')
            ->setParameter('sku', $sku)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Return all products belonging to a given category.
     *
     * @return Product[]
     */
    public function findByCategory(int $categoryId): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.category = :categoryId')
            ->setParameter('categoryId', $categoryId)
            ->orderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Return all active products, used e.g. for storefront API.
     *
     * @return Product[]
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.category', 'c')
            ->addSelect('c')
            ->andWhere('p.status = :status')
            ->setParameter('status', Product::STATUS_ACTIVE)
            ->orderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Full-text style search across name, SKU, and description.
     *
     * @return Product[]
     */
    public function search(string $term, int $limit = 50): array
    {
        $pattern = '%'.addcslashes($term, '%_').'%';

        return $this->createQueryBuilder('p')
            ->andWhere('p.name LIKE :term OR p.sku LIKE :term OR p.description LIKE :term')
            ->setParameter('term', $pattern)
            ->orderBy('p.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Count products grouped by status — useful for dashboard stats.
     *
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.status, COUNT(p.id) AS cnt')
            ->groupBy('p.status')
            ->getQuery()
            ->getArrayResult();

        $result = [];
        foreach ($rows as $row) {
            $result[$row['status']] = (int) $row['cnt'];
        }

        return $result;
    }

    /**
     * Shared query builder that applies common filters.
     *
     * @param array{status?: string, category?: int, search?: string} $filters
     */
    private function buildFilteredQuery(array $filters): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.category', 'c')
            ->addSelect('c');

        if (!empty($filters['status'])) {
            $qb->andWhere('p.status = :status')
               ->setParameter('status', $filters['status']);
        }

        if (!empty($filters['category'])) {
            $qb->andWhere('p.category = :category')
               ->setParameter('category', $filters['category']);
        }

        if (!empty($filters['search'])) {
            $pattern = '%'.addcslashes($filters['search'], '%_').'%';
            $qb->andWhere('p.name LIKE :search OR p.sku LIKE :search')
               ->setParameter('search', $pattern);
        }

        return $qb;
    }
}
