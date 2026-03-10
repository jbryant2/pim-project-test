<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Integration tests for the Product REST API.
 *
 * These tests spin up a real Symfony kernel and talk to an in-memory test
 * database (configured via phpunit.xml.dist / .env.test).
 *
 * Run with: php bin/phpunit tests/Controller/ProductApiControllerTest.php
 */
class ProductApiControllerTest extends WebTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purgeDatabase();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    // ── List ────────────────────────────────────────────────────────────

    public function testListReturnsEmptyDataArray(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/products');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');

        $body = $this->decodeJson($client->getResponse()->getContent());
        $this->assertArrayHasKey('data', $body);
        $this->assertArrayHasKey('meta', $body);
        $this->assertSame(0, $body['meta']['total']);
    }

    public function testListPaginatesCorrectly(): void
    {
        $this->createProducts(30);

        $client = static::createClient();
        $client->request('GET', '/api/products?limit=10&page=1');

        $body = $this->decodeJson($client->getResponse()->getContent());
        $this->assertCount(10, $body['data']);
        $this->assertSame(30, $body['meta']['total']);
        $this->assertSame(3, $body['meta']['pages']);
    }

    public function testListFiltersbyStatus(): void
    {
        $this->createProducts(5, Product::STATUS_ACTIVE);
        $this->createProducts(3, Product::STATUS_DRAFT);

        $client = static::createClient();
        $client->request('GET', '/api/products?status=active');

        $body = $this->decodeJson($client->getResponse()->getContent());
        $this->assertSame(5, $body['meta']['total']);
    }

    // ── Show ─────────────────────────────────────────────────────────────

    public function testShowReturnsProductData(): void
    {
        $product = $this->createProduct('Test Widget', 'TST-001');

        $client = static::createClient();
        $client->request('GET', '/api/products/'.$product->getId());

        $this->assertResponseIsSuccessful();
        $body = $this->decodeJson($client->getResponse()->getContent());

        $this->assertSame('Test Widget', $body['data']['name']);
        $this->assertSame('TST-001', $body['data']['sku']);
    }

    public function testShowReturns404ForUnknownProduct(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/products/99999');

        $this->assertResponseStatusCodeSame(404);
    }

    // ── Create ───────────────────────────────────────────────────────────

    public function testCreateProductReturns201(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/products', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'name' => 'Brand New Widget',
            'sku' => 'BNW-100',
            'price' => 49.99,
            'stock' => 200,
            'status' => 'active',
        ]));

        $this->assertResponseStatusCodeSame(201);
        $body = $this->decodeJson($client->getResponse()->getContent());
        $this->assertSame('BNW-100', $body['data']['sku']);
        $this->assertSame(49.99, $body['data']['price']);
    }

    public function testCreateProductValidatesRequiredFields(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/products', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'price' => 10.00,
        ]));

        $this->assertResponseStatusCodeSame(422);
        $body = $this->decodeJson($client->getResponse()->getContent());
        $this->assertArrayHasKey('errors', $body);
    }

    public function testCreateWithDuplicateSkuReturns422(): void
    {
        $this->createProduct('Existing', 'DUP-001');

        $client = static::createClient();
        $client->request('POST', '/api/products', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'name' => 'Another',
            'sku' => 'DUP-001',
        ]));

        $this->assertResponseStatusCodeSame(422);
    }

    // ── Update ───────────────────────────────────────────────────────────

    public function testPutUpdatesProduct(): void
    {
        $product = $this->createProduct('Original', 'UPD-001');

        $client = static::createClient();
        $client->request('PUT', '/api/products/'.$product->getId(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'name' => 'Updated Name',
            'sku' => 'UPD-001',
            'status' => 'active',
        ]));

        $this->assertResponseIsSuccessful();
        $body = $this->decodeJson($client->getResponse()->getContent());
        $this->assertSame('Updated Name', $body['data']['name']);
        $this->assertSame('active', $body['data']['status']);
    }

    public function testPatchUpdatesOnlySuppliedFields(): void
    {
        $product = $this->createProduct('Stable Name', 'PCH-001', 25.00, 10);

        $client = static::createClient();
        $client->request('PATCH', '/api/products/'.$product->getId(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'stock' => 999,
        ]));

        $this->assertResponseIsSuccessful();
        $body = $this->decodeJson($client->getResponse()->getContent());
        // Name unchanged, stock updated
        $this->assertSame('Stable Name', $body['data']['name']);
        $this->assertSame(999, $body['data']['stock']);
    }

    // ── Delete ───────────────────────────────────────────────────────────

    public function testDeleteProductReturns204(): void
    {
        $product = $this->createProduct('To Delete', 'DEL-001');

        $client = static::createClient();
        $client->request('DELETE', '/api/products/'.$product->getId());

        $this->assertResponseStatusCodeSame(204);
    }

    public function testDeletedProductIsNoLongerAccessible(): void
    {
        $product = $this->createProduct('Gone', 'GNE-001');
        $id = $product->getId();

        $client = static::createClient();
        $client->request('DELETE', '/api/products/'.$id);
        $this->assertResponseStatusCodeSame(204);

        $client->request('GET', '/api/products/'.$id);
        $this->assertResponseStatusCodeSame(404);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function createProduct(
        string $name,
        string $sku,
        float $price = 0.0,
        int $stock = 0,
        string $status = Product::STATUS_DRAFT,
    ): Product {
        $product = (new Product())
            ->setName($name)
            ->setSku($sku)
            ->setPrice($price)
            ->setStock($stock)
            ->setStatus($status);

        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    /**
     * @param int $count Number of products to create
     */
    private function createProducts(int $count, string $status = Product::STATUS_DRAFT): void
    {
        for ($i = 1; $i <= $count; ++$i) {
            $this->em->persist(
                (new Product())
                    ->setName("Product $i")
                    ->setSku(sprintf('SKU-%04d', $i))
                    ->setStatus($status)
            );
        }
        $this->em->flush();
    }

    private function purgeDatabase(): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\Product')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Category')->execute();
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string|false $content): array
    {
        $this->assertNotFalse($content);

        return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }
}
