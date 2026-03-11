# PIM — Product Information Manager

A lightweight, Pimcore-inspired **Product Information Manager** built on **Symfony 7**. Designed as a portfolio project that demonstrates professional PHP application architecture: clean service layer, repository pattern, REST API, Twig admin UI, CSV import/export, and a full Docker Compose setup.

---

## Table of Contents

- [Overview](#overview)
- [Architecture](#architecture)
- [Setup](#setup)
- [Admin UI](#admin-ui)
- [REST API](#rest-api)
- [CSV Import / Export](#csv-import--export)
- [Running Tests](#running-tests)
- [Design Decisions](#design-decisions)
- [What's Next](#whats-next)

---

## Overview

| Feature | Details |
|---|---|
| **Products** | Name, SKU, description, price, stock, status, free-form JSON attributes |
| **Categories** | Hierarchical tree (unlimited depth via self-referential relation) |
| **Admin UI** | Full CRUD via Twig templates — no JavaScript framework required |
| **REST API** | JSON endpoints for all resources (list, show, create, update, delete) |
| **CSV Import** | Upsert semantics keyed on SKU; extra columns become product attributes |
| **CSV Export** | Filtered export with consistent column headers |
| **Docker** | PHP-FPM 8.3 + Nginx + MySQL 8 — one command to start |
| **Tests** | PHPUnit unit tests (import service) + integration tests (API endpoints) |

---

## Architecture

```
src/
├── Controller/
│   ├── Admin/                  # Twig-rendered admin controllers (thin — delegate to services)
│   │   ├── DashboardController.php
│   │   ├── CategoryController.php
│   │   └── ProductController.php
│   └── Api/                    # JSON REST controllers
│       ├── CategoryApiController.php
│       └── ProductApiController.php
├── Entity/
│   ├── Category.php            # Self-referential tree via parent/children collections
│   └── Product.php             # Core product with JSON attribute bag
├── Form/
│   ├── CategoryType.php
│   ├── ProductType.php
│   └── CsvImportType.php
├── Repository/
│   ├── CategoryRepository.php  # findFullTree(), findBySlug(), isSlugTaken()
│   └── ProductRepository.php   # findPaginated(), findBySku(), countByStatus(), search()
├── Service/
│   ├── SlugGenerator.php       # Pure function: text → URL-safe slug
│   ├── ImportResult.php        # Value object capturing per-row import outcomes
│   ├── ProductImportService.php# CSV parsing + upsert logic
│   └── ProductExportService.php# Builds CSV from paginated query results
└── DataFixtures/
    └── AppFixtures.php         # Demo data for development
```

### Key patterns

- **Thin controllers** — controllers handle HTTP concerns only (parse request, call service, render response). Business logic lives in the service layer.
- **Repository pattern** — all database queries are encapsulated in typed repository methods. No `$em->createQuery()` calls outside repositories.
- **Upsert imports** — CSV rows are matched by SKU, so re-importing an edited export is safe and idempotent.
- **JSON attribute bag** — products have a `attributes: JSON` column that stores free-form key/value pairs (colour, brand, dimensions, etc.) without schema migrations. This mirrors Pimcore's dynamic attribute approach at a smaller scale.

---

## Setup

### Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop) (or Docker Engine + Compose v2)
- Git

### Quick start

```bash
# 1. Clone the repository
git clone <your-repo-url> pim
cd pim

# 2. Copy environment file
cp .env.example .env
# Edit .env if you need to change ports or credentials

# 3. Start containers
docker compose up -d --build

# 4. Install PHP dependencies
docker compose exec php composer install

# 5. Run database migrations
docker compose exec php bin/console doctrine:migrations:migrate --no-interaction

# 6. (Optional) Load demo data
docker compose exec php bin/console doctrine:fixtures:load --no-interaction
```

The admin UI is available at **http://localhost:8080**
The REST API base URL is **http://localhost:8080/api**

### Container reference

| Service | Port | Description |
|---|---|---|
| `nginx` | 8080 | Web server / reverse proxy |
| `php` | 9000 (internal) | PHP-FPM application |
| `db` | 3307 (host) | MySQL 8 database |

---

## Admin UI

Navigate to `http://localhost:8080` to access the admin panel.

| Page | URL |
|---|---|
| Dashboard | `/` |
| Product list | `/admin/products` |
| New product | `/admin/products/new` |
| Category tree | `/admin/categories` |
| CSV import | `/admin/products/import/csv` |
| CSV export | `/admin/products/export/csv` |

---

## REST API

All endpoints return and accept `application/json`. Error responses use consistent shapes:

```json
// Validation error (422)
{ "errors": [{ "field": "sku", "message": "This value should not be blank." }] }

// Not found (404) — Symfony default
{ "title": "An error occurred", "status": 404 }
```

### Products

#### `GET /api/products`

List products with optional filtering and pagination.

**Query parameters:**

| Param | Type | Description |
|---|---|---|
| `page` | int | Page number (default: 1) |
| `limit` | int | Items per page (default: 25, max: 100) |
| `status` | string | Filter by status (`active` / `inactive` / `draft`) |
| `category` | int | Filter by category ID |
| `search` | string | Search in name and SKU |

**Response:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Wireless Headphones Pro",
      "sku": "WHP-001",
      "description": "...",
      "price": 79.99,
      "stock": 50,
      "status": "active",
      "attributes": { "colour": "Black", "brand": "SoundCore" },
      "category": { "id": 3, "name": "Audio", "slug": "audio" },
      "created_at": "2025-03-05T10:00:00+00:00",
      "updated_at": "2025-03-05T10:00:00+00:00"
    }
  ],
  "meta": { "total": 42, "page": 1, "pages": 2, "limit": 25 }
}
```

#### `GET /api/products/{id}`

Returns a single product.

#### `POST /api/products`

Creates a product. Required fields: `name`, `sku`.

```json
{
  "name": "New Widget",
  "sku": "WGT-NEW",
  "price": 29.99,
  "stock": 100,
  "status": "draft",
  "category_id": 3,
  "attributes": { "colour": "Red" }
}
```

#### `PUT /api/products/{id}`

Full replacement (all fields required in body).

#### `PATCH /api/products/{id}`

Partial update — only include the fields you want to change.

#### `DELETE /api/products/{id}`

Deletes the product. Returns `204 No Content`.

---

### Categories

#### `GET /api/categories`

Returns the full category tree (root categories with nested children).

```json
{
  "data": [
    {
      "id": 1,
      "name": "Electronics",
      "slug": "electronics",
      "description": null,
      "position": 0,
      "parent_id": null,
      "product_count": 0,
      "children": [
        { "id": 3, "name": "Audio", "slug": "audio", "children": [] }
      ],
      "created_at": "2025-03-05T10:00:00+00:00"
    }
  ]
}
```

#### `GET /api/categories/{id}`

Returns a single category with its direct children.

#### `POST /api/categories`

Creates a category. Required: `name`. Optional: `description`, `position`, `parent_id`.

#### `PUT /api/categories/{id}`

Full update of a category.

#### `DELETE /api/categories/{id}`

Deletes the category. Returns `409 Conflict` if the category has products.

---

## CSV Import / Export

### Import

Upload a CSV file at `/admin/products/import/csv`.

**Required columns:** `name`, `sku`
**Optional columns:** `description`, `price`, `stock`, `status`, `category_name`
**Extra columns:** automatically stored as product attributes

Import semantics:
- Rows are **upserted** on SKU — existing products are updated, not duplicated
- Invalid rows are recorded as errors; valid rows are committed regardless
- `category_name` is matched case-sensitively to existing category names

Example:
```csv
name,sku,price,stock,status,category_name,colour
Wireless Headphones Pro,WHP-001,79.99,50,active,Electronics,Black
USB-C Hub 7-Port,HUB-007,34.99,120,active,Electronics,Silver
```

### Export

`GET /admin/products/export/csv` — downloads a CSV of all products (or pass `?status=active&category=3` to filter).

The exported format is compatible with the importer, so you can export → edit → re-import.

A sample CSV is provided in [`docs/sample-import.csv`](docs/sample-import.csv).

---

## Running Tests

```bash
# Run all tests
docker compose exec php bin/phpunit

# Unit tests only
docker compose exec php bin/phpunit tests/Service/

# API integration tests (requires test database)
docker compose exec php bin/phpunit tests/Controller/

# With coverage report (requires Xdebug or PCOV)
docker compose exec php bin/phpunit --coverage-text
```

> **Note:** Integration tests use a separate `pim_db_test` database (configured via `dbname_suffix: _test` in `doctrine.yaml`). The test database is created automatically when you run migrations in the test environment:
> ```bash
> docker compose exec php bin/console doctrine:database:create --env=test
> docker compose exec php bin/console doctrine:migrations:migrate --env=test --no-interaction
> ```

---

## Design Decisions

**Why manual controllers instead of API Platform?**
API Platform is powerful but generates a lot of magic that obscures how things work — not ideal for a portfolio piece. Manual controllers make every HTTP decision explicit and auditable.

**Why a JSON attribute bag instead of EAV tables?**
Entity-Attribute-Value with relational tables is complex to query and maintain. MySQL's native JSON column gives us flexible schema-less storage with decent query support, while keeping the entity model simple. For a production PIM at scale you might reach for Elasticsearch.

**Why `DateTimeImmutable` throughout?**
Mutable `DateTime` objects can cause subtle bugs when they're shared (Doctrine's identity map). `DateTimeImmutable` eliminates this class of issue entirely.

**Why self-referential `parent/children` instead of nested sets or closure tables?**
For typical PIM category trees (depth < 5, node count < 1000) the simple adjacency list is sufficient and far easier to maintain. Nested sets would be the right choice if we needed frequent subtree queries on very large trees.

**Slug generation without a library**
We implement a simple transliteration + regex approach rather than pulling in `cocur/slugify`. It handles the common cases and keeps the dependency list short.

---

## What's Next

Given more time, the following would be natural additions:

1. **User authentication** — Symfony Security component with role-based access control (editor, manager, admin).
2. **Channel / output publishing** — products can be published to multiple "channels" (website, mobile app, marketplace) with channel-specific overrides. This is the core concept behind Pimcore.
3. **Webhook notifications** — emit events (product created, updated, status changed) to registered HTTP endpoints so downstream systems stay in sync without polling.
4. **Elasticsearch integration** — replace the LIKE-based search with full-text search + faceting for large catalogs.
5. **Media assets** — attach images and documents to products with automatic thumbnail generation.
6. **Audit log** — track every change with who made it and when, via a Doctrine event subscriber.
7. **Scheduled exports** — background jobs (Symfony Messenger) to push CSVs to S3/SFTP on a schedule.
