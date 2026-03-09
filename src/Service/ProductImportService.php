<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Handles CSV-based product imports.
 *
 * Expected CSV format (header row required):
 *   name, sku, description, price, stock, status, category_name, [any additional attribute columns]
 *
 * Unknown columns beyond the standard set are stored as free-form attributes on the product.
 * Rows with duplicate SKUs are updated (upsert semantics) rather than rejected.
 */
class ProductImportService
{
    private const REQUIRED_COLUMNS = ['name', 'sku'];
    private const STANDARD_COLUMNS = ['name', 'sku', 'description', 'price', 'stock', 'status', 'category_name'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $productRepository,
        private readonly CategoryRepository $categoryRepository,
    ) {
    }

    /**
     * Parse and import products from a CSV string.
     *
     * @throws \InvalidArgumentException When the CSV structure is invalid.
     * @return ImportResult
     */
    public function importFromString(string $csvContent): ImportResult
    {
        $lines = $this->parseCsv($csvContent);

        if (count($lines) < 2) {
            throw new \InvalidArgumentException('CSV must contain a header row and at least one data row.');
        }

        $headers = array_map('trim', array_map('strtolower', $lines[0]));
        $this->validateHeaders($headers);

        $result = new ImportResult();
        // Category cache to avoid repeated DB lookups within a single import batch
        $categoryCache = [];

        foreach (array_slice($lines, 1) as $lineIndex => $row) {
            // Skip blank lines (e.g. trailing newline in file)
            if (array_filter($row, fn(string $v) => $v !== '') === []) {
                continue;
            }

            $rowNumber = $lineIndex + 2; // +1 for 0-index, +1 for header

            try {
                $data = $this->mapRowToData($headers, $row);
                $product = $this->upsertProduct($data, $categoryCache);
                $this->entityManager->persist($product);
                $result->addSuccess($rowNumber, $data['sku'] ?? '');
            } catch (\Throwable $e) {
                $result->addError($rowNumber, $e->getMessage());
            }
        }

        if ($result->getSuccessCount() > 0) {
            $this->entityManager->flush();
        }

        return $result;
    }

    /**
     * Import from an uploaded file path.
     *
     * @throws \RuntimeException When the file cannot be read.
     */
    public function importFromFile(string $filePath): ImportResult
    {
        if (!is_readable($filePath)) {
            throw new \RuntimeException(sprintf('File "%s" is not readable.', $filePath));
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new \RuntimeException(sprintf('Could not read file "%s".', $filePath));
        }

        return $this->importFromString($content);
    }

    /**
     * Parse raw CSV text into a 2D array of strings.
     *
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $content): array
    {
        // Normalise line endings
        $content = str_replace(["\r\n", "\r"], "\n", trim($content));
        $lines = [];

        foreach (explode("\n", $content) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parsed = str_getcsv($line);
            $lines[] = array_map('trim', $parsed);
        }

        return $lines;
    }

    /**
     * @param string[] $headers
     * @throws \InvalidArgumentException
     */
    private function validateHeaders(array $headers): void
    {
        foreach (self::REQUIRED_COLUMNS as $required) {
            if (!in_array($required, $headers, true)) {
                throw new \InvalidArgumentException(
                    sprintf('Required column "%s" is missing from the CSV header.', $required)
                );
            }
        }
    }

    /**
     * Map a raw CSV row to a normalised associative array.
     *
     * @param string[] $headers
     * @param string[] $row
     * @return array<string, string>
     */
    private function mapRowToData(array $headers, array $row): array
    {
        // Pad row if it has fewer columns than header (trailing empty values)
        $row = array_pad($row, count($headers), '');

        return array_combine($headers, $row);
    }

    /**
     * Create or update a product from a data row.
     * Upsert is keyed on SKU.
     *
     * @param array<string, string> $data
     * @param array<string, Category|null> $categoryCache
     * @throws \InvalidArgumentException
     */
    private function upsertProduct(array $data, array &$categoryCache): Product
    {
        $sku = strtoupper(trim($data['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('SKU cannot be empty.');
        }

        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw new \InvalidArgumentException('Name cannot be empty.');
        }

        $product = $this->productRepository->findBySku($sku) ?? new Product();
        $product->setName($name);
        $product->setSku($sku);

        if (isset($data['description']) && $data['description'] !== '') {
            $product->setDescription($data['description']);
        }

        if (isset($data['price']) && $data['price'] !== '') {
            $price = filter_var($data['price'], FILTER_VALIDATE_FLOAT);
            if ($price === false || $price < 0) {
                throw new \InvalidArgumentException(sprintf('Invalid price value "%s".', $data['price']));
            }
            $product->setPrice($price);
        }

        if (isset($data['stock']) && $data['stock'] !== '') {
            $stock = filter_var($data['stock'], FILTER_VALIDATE_INT);
            if ($stock === false || $stock < 0) {
                throw new \InvalidArgumentException(sprintf('Invalid stock value "%s".', $data['stock']));
            }
            $product->setStock($stock);
        }

        if (!empty($data['status'])) {
            $status = strtolower(trim($data['status']));
            if (!in_array($status, Product::STATUSES, true)) {
                throw new \InvalidArgumentException(sprintf('Invalid status "%s".', $data['status']));
            }
            $product->setStatus($status);
        }

        if (!empty($data['category_name'])) {
            $categoryName = trim($data['category_name']);
            if (!array_key_exists($categoryName, $categoryCache)) {
                $categoryCache[$categoryName] = $this->categoryRepository->findOneBy(['name' => $categoryName]);
            }
            $product->setCategory($categoryCache[$categoryName]);
        }

        // Remaining non-standard columns become product attributes
        foreach ($data as $key => $value) {
            if (!in_array($key, self::STANDARD_COLUMNS, true) && $value !== '') {
                $product->setAttribute($key, $value);
            }
        }

        return $product;
    }
}
