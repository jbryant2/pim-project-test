<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Category;
use App\Entity\Product;
use App\Service\SlugGenerator;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Seeds the database with realistic demo data for development and testing.
 *
 * Run: docker compose exec php bin/console doctrine:fixtures:load
 */
class AppFixtures extends Fixture
{
    public function __construct(private readonly SlugGenerator $slugGenerator)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $categories = $this->loadCategories($manager);
        $this->loadProducts($manager, $categories);
    }

    /**
     * @return array<string, Category>
     */
    private function loadCategories(ObjectManager $manager): array
    {
        $tree = [
            'Electronics' => ['Smartphones', 'Laptops', 'Audio', 'Accessories'],
            'Clothing' => ['Men', 'Women', 'Kids'],
            'Home & Garden' => ['Furniture', 'Kitchen', 'Outdoor'],
            'Stationery' => [],
        ];

        $categories = [];

        foreach ($tree as $rootName => $children) {
            $root = $this->makeCategory($rootName);
            $manager->persist($root);
            $categories[$rootName] = $root;

            foreach ($children as $childName) {
                $child = $this->makeCategory($childName, $root);
                $manager->persist($child);
                $categories[$childName] = $child;
            }
        }

        $manager->flush();

        return $categories;
    }

    private function makeCategory(string $name, ?Category $parent = null): Category
    {
        $cat = new Category();
        $cat->setName($name);
        $cat->setSlug($this->slugGenerator->generate($name));
        $cat->setParent($parent);
        $cat->setDescription("Demo category: $name");

        return $cat;
    }

    /**
     * @param array<string, Category> $categories
     */
    private function loadProducts(ObjectManager $manager, array $categories): void
    {
        $products = [
            ['Wireless Headphones Pro', 'WHP-001', 'Premium noise-cancelling over-ear headphones.', 79.99, 50, Product::STATUS_ACTIVE, 'Audio', ['colour' => 'Black', 'brand' => 'SoundCore', 'connectivity' => 'Bluetooth 5.3']],
            ['USB-C Hub 7-Port', 'HUB-007', 'Expand your laptop with 7 USB-C and USB-A ports.', 34.99, 120, Product::STATUS_ACTIVE, 'Accessories', ['colour' => 'Silver', 'ports' => '7']],
            ['Mechanical Keyboard TKL', 'KBD-TKL', 'Tenkeyless mechanical keyboard with Cherry MX switches.', 119.00, 30, Product::STATUS_ACTIVE, 'Accessories', ['switch_type' => 'Cherry MX Red', 'layout' => 'TKL']],
            ['Leather Notebook A5', 'NB-A5', 'Premium leather-bound dotted notebook, 200 pages.', 12.50, 200, Product::STATUS_ACTIVE, 'Stationery', ['cover' => 'Genuine Leather', 'pages' => '200', 'ruling' => 'Dotted']],
            ['Standing Desk Converter', 'DSK-CONV', 'Height-adjustable desk riser for sit-stand working.', 249.00, 15, Product::STATUS_ACTIVE, 'Furniture', ['max_weight_kg' => '20', 'adjustment' => 'Manual']],
            ['Smartphone X12 Pro', 'PHN-X12', '6.7" OLED, 256GB, 5G capable.', 899.00, 8, Product::STATUS_ACTIVE, 'Smartphones', ['storage_gb' => '256', 'display' => '6.7" OLED', 'connectivity' => '5G']],
            ['Bamboo Cutting Board Set', 'KIT-BCB', 'Set of 3 organic bamboo cutting boards.', 29.99, 75, Product::STATUS_ACTIVE, 'Kitchen', ['material' => 'Bamboo', 'pieces' => '3']],
            ['Trail Running Shoes M', 'SHO-TR-M', 'Lightweight trail runners with Vibram sole.', 149.99, 40, Product::STATUS_ACTIVE, 'Men', ['material' => 'Mesh + Rubber', 'sole' => 'Vibram']],
            ['Yoga Mat Premium', 'YOG-MAT', '6mm thick non-slip yoga mat, eco-friendly TPE.', 45.00, 60, Product::STATUS_DRAFT, 'Women', ['thickness_mm' => '6', 'material' => 'TPE']],
            ['4K Webcam Ultra', 'WEB-4K', '4K 30fps webcam with autofocus and ring light.', 89.99, 0, Product::STATUS_INACTIVE, 'Accessories', ['resolution' => '4K', 'fps' => '30']],
            ['Laptop Stand Aluminium', 'STN-ALU', 'Adjustable aluminium laptop stand, folds flat.', 39.99, 90, Product::STATUS_DRAFT, 'Accessories', ['material' => 'Aluminium', 'compatible' => '11-17"']],
            ['Kids Rain Jacket', 'CLO-KRJ', 'Waterproof and windproof rain jacket for ages 4-12.', 34.99, 45, Product::STATUS_ACTIVE, 'Kids', ['waterproof' => 'Yes', 'age_range' => '4-12']],
        ];

        foreach ($products as [$name, $sku, $desc, $price, $stock, $status, $catName, $attrs]) {
            $product = new Product();
            $product->setName($name);
            $product->setSku($sku);
            $product->setDescription($desc);
            $product->setPrice($price);
            $product->setStock($stock);
            $product->setStatus($status);
            $product->setAttributes($attrs);
            $product->setCategory($categories[$catName] ?? null);

            $manager->persist($product);
        }

        $manager->flush();
    }
}
