<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;

/**
 * Exports products to CSV format.
 *
 * The exported columns mirror the import format so that an export can be
 * re-imported after editing — a common PIM workflow.
 */
class ProductExportService
{
    private const STANDARD_COLUMNS = ['id', 'name', 'sku', 'description', 'price', 'stock', 'status', 'category_name', 'created_at', 'updated_at'];

    public function __construct(
        private readonly ProductRepository $productRepository,
    ) {
    }

    /**
     * Export all products (or a filtered subset) to a CSV string.
     *
     * @param array{status?: string, category?: int, search?: string} $filters
     */
    public function exportToCsvString(array $filters = []): string
    {
        $result = $this->productRepository->findPaginated(1, 10000, $filters);
        /** @var Product[] $products */
        $products = $result['items'];

        return $this->buildCsv($products);
    }

    /**
     * @param Product[] $products
     */
    private function buildCsv(array $products): string
    {
        // Collect the union of all attribute keys to make dynamic columns consistent
        $attributeKeys = $this->collectAttributeKeys($products);

        $headers = array_merge(self::STANDARD_COLUMNS, $attributeKeys);

        $output = fopen('php://temp', 'r+');
        if ($output === false) {
            throw new \RuntimeException('Failed to open temp stream for CSV generation.');
        }

        fputcsv($output, $headers);

        foreach ($products as $product) {
            $row = [
                $product->getId(),
                $product->getName(),
                $product->getSku(),
                $product->getDescription() ?? '',
                $product->getPrice() ?? '',
                $product->getStock(),
                $product->getStatus(),
                $product->getCategory()?->getName() ?? '',
                $product->getCreatedAt()->format('Y-m-d H:i:s'),
                $product->getUpdatedAt()->format('Y-m-d H:i:s'),
            ];

            foreach ($attributeKeys as $key) {
                $row[] = $product->getAttribute($key, '');
            }

            fputcsv($output, $row);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv !== false ? $csv : '';
    }

    /**
     * Gather every attribute key used across all products so we can build a
     * consistent header row.
     *
     * @param Product[] $products
     * @return string[]
     */
    private function collectAttributeKeys(array $products): array
    {
        $keys = [];
        foreach ($products as $product) {
            foreach (array_keys($product->getAttributes()) as $key) {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }
}
