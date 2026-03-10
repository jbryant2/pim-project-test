<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Category;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\ImportResult;
use App\Service\ProductImportService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the CSV import service.
 *
 * We mock the Doctrine layer so these tests run without a database.
 */
class ProductImportServiceTest extends TestCase
{
    private EntityManagerInterface&MockObject $em;
    private ProductRepository&MockObject $productRepository;
    private CategoryRepository&MockObject $categoryRepository;
    private ProductImportService $service;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->productRepository = $this->createMock(ProductRepository::class);
        $this->categoryRepository = $this->createMock(CategoryRepository::class);

        $this->service = new ProductImportService(
            $this->em,
            $this->productRepository,
            $this->categoryRepository,
        );
    }

    public function testImportValidCsvCreatesNewProducts(): void
    {
        $csv = <<<CSV
        name,sku,price,stock,status
        Widget Alpha,WGT-001,9.99,100,active
        Widget Beta,WGT-002,19.99,50,draft
        CSV;

        $this->productRepository
            ->method('findBySku')
            ->willReturn(null); // no existing products — all new

        $this->em->expects($this->exactly(2))->method('persist');
        $this->em->expects($this->once())->method('flush');

        $result = $this->service->importFromString($csv);

        $this->assertInstanceOf(ImportResult::class, $result);
        $this->assertSame(2, $result->getSuccessCount());
        $this->assertSame(0, $result->getErrorCount());
        $this->assertTrue($result->isFullSuccess());
    }

    public function testImportUpsertsExistingProductBySku(): void
    {
        $existing = new Product();
        $existing->setName('Old Name');
        $existing->setSku('WGT-001');

        $csv = <<<CSV
        name,sku,price,stock,status
        New Name,WGT-001,15.00,75,active
        CSV;

        $this->productRepository
            ->method('findBySku')
            ->with('WGT-001')
            ->willReturn($existing);

        $this->em->expects($this->once())->method('persist')->with(
            $this->callback(fn(Product $p) => $p->getName() === 'New Name' && $p->getSku() === 'WGT-001')
        );

        $result = $this->service->importFromString($csv);

        $this->assertSame(1, $result->getSuccessCount());
        $this->assertSame(0, $result->getErrorCount());
    }

    public function testImportStoresExtraColumnsAsAttributes(): void
    {
        $csv = <<<CSV
        name,sku,colour,material
        Blue Chair,CHR-001,blue,plastic
        CSV;

        $this->productRepository->method('findBySku')->willReturn(null);

        $persistedProduct = null;
        $this->em
            ->method('persist')
            ->willReturnCallback(function (Product $p) use (&$persistedProduct) {
                $persistedProduct = $p;
            });

        $this->service->importFromString($csv);

        $this->assertNotNull($persistedProduct);
        $this->assertSame('blue', $persistedProduct->getAttribute('colour'));
        $this->assertSame('plastic', $persistedProduct->getAttribute('material'));
    }

    public function testImportWithMissingRequiredHeaderThrowsException(): void
    {
        $csv = <<<CSV
        description,price
        Some product,9.99
        CSV;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/column "name" is missing/i');

        $this->service->importFromString($csv);
    }

    public function testImportWithEmptySkuRecordsError(): void
    {
        $csv = <<<CSV
        name,sku
        Valid Product,SKU-001
        No SKU Product,
        CSV;

        $this->productRepository->method('findBySku')->willReturn(null);
        $this->em->method('persist');
        $this->em->method('flush');

        $result = $this->service->importFromString($csv);

        $this->assertSame(1, $result->getSuccessCount());
        $this->assertSame(1, $result->getErrorCount());
        $this->assertStringContainsString('SKU cannot be empty', $result->getErrors()[0]['message']);
    }

    public function testImportWithInvalidPriceRecordsError(): void
    {
        $csv = <<<CSV
        name,sku,price
        Bad Price Product,BAD-001,not-a-number
        CSV;

        $this->productRepository->method('findBySku')->willReturn(null);

        $result = $this->service->importFromString($csv);

        $this->assertSame(0, $result->getSuccessCount());
        $this->assertSame(1, $result->getErrorCount());
        $this->assertStringContainsString('Invalid price', $result->getErrors()[0]['message']);
    }

    public function testImportWithInvalidStatusRecordsError(): void
    {
        $csv = <<<CSV
        name,sku,status
        Bad Status,BST-001,published
        CSV;

        $this->productRepository->method('findBySku')->willReturn(null);

        $result = $this->service->importFromString($csv);

        $this->assertSame(1, $result->getErrorCount());
        $this->assertStringContainsString('Invalid status', $result->getErrors()[0]['message']);
    }

    public function testImportResolvesKnownCategoryByName(): void
    {
        $category = new Category();
        $category->setName('Electronics');
        $category->setSlug('electronics');

        $csv = <<<CSV
        name,sku,category_name
        Gadget X,GDG-001,Electronics
        CSV;

        $this->productRepository->method('findBySku')->willReturn(null);
        $this->categoryRepository
            ->method('findOneBy')
            ->with(['name' => 'Electronics'])
            ->willReturn($category);

        $persistedProduct = null;
        $this->em
            ->method('persist')
            ->willReturnCallback(function (Product $p) use (&$persistedProduct) {
                $persistedProduct = $p;
            });

        $this->service->importFromString($csv);

        $this->assertSame($category, $persistedProduct?->getCategory());
    }

    public function testImportWithOnlyHeaderRowThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/at least one data row/i');

        $this->service->importFromString('name,sku');
    }

    public function testFlushIsSkippedWhenAllRowsFail(): void
    {
        $csv = <<<CSV
        name,sku
        ,
        ,
        CSV;

        $this->em->expects($this->never())->method('flush');

        $result = $this->service->importFromString($csv);

        $this->assertSame(0, $result->getSuccessCount());
    }
}
