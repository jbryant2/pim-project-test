<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create the products table.
 */
final class Version20250305110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create products table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE products (
            id INT AUTO_INCREMENT NOT NULL,
            category_id INT DEFAULT NULL,
            name VARCHAR(200) NOT NULL,
            sku VARCHAR(100) NOT NULL,
            description LONGTEXT DEFAULT NULL,
            price NUMERIC(10, 2) DEFAULT NULL,
            stock INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT \'draft\',
            attributes JSON DEFAULT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_B3BA5A5AF9038C4 (sku),
            INDEX IDX_B3BA5A5A12469DE2 (category_id),
            INDEX idx_product_sku (sku),
            INDEX idx_product_status (status),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE products ADD CONSTRAINT FK_B3BA5A5A12469DE2
            FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE products DROP FOREIGN KEY FK_B3BA5A5A12469DE2');
        $this->addSql('DROP TABLE products');
    }
}
