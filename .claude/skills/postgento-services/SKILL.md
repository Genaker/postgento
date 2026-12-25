---
name: postgento-services
description: Work with a PostGento database from Go, Python, Node.js or Rust through GoGento, PyGento, NodeJento and RustGento. Use when asked to write a fast API, an import, a data job, an AI service or a storefront next to PostGento in another language, or to connect one of these projects to PostgreSQL.
---

# Services in other languages

The same database, without PHP:

| Language | Project | Good for |
|---|---|---|
| Go | [GoGento](https://github.com/Genaker/GoGento) | REST and GraphQL APIs, realtime, product import |
| Python | [PyGento](https://github.com/Genaker/PyGento) | Data work, machine learning, scripts, FastAPI |
| Node.js | [NodeJento](https://github.com/Genaker/nodejento) | Services and storefronts in JavaScript |
| Rust | [RustGento](https://github.com/Genaker/RustGento) | Import and APIs with little memory |

Read "Postgres / PostGento" in the README of the project first: it says what was tested and what is missing.

## Connect

All four use MySQL unless told otherwise, so `DB_DRIVER=postgres` is always needed.

    # GoGento, RustGento
    DB_DRIVER=postgres POSTGRES_HOST=127.0.0.1 POSTGRES_PORT=5432 POSTGRES_USER=... POSTGRES_PASS=... POSTGRES_DB=magento

    # PyGento, NodeJento
    DB_DRIVER=postgres DB_HOST=127.0.0.1 DB_PORT=5432 DB_USER=... DB_PASSWORD=... DB_NAME=magento

Magento writes the port into the host (`db:5432` in `app/etc/env.php`); here they are two settings. A service that only
reads gets its own user of PostgreSQL with the `SELECT` right.

## Write safely

- Magento's rules (prices, stock, orders, permissions, events) live in PHP. Read freely. Write products, stock and prices
  through the importers of these projects. Orders, payments and customers go through Magento's REST API.
- After writing to the catalog run `bin/magento indexer:reindex` and clean the cache. In the mode "Update by Schedule"
  triggers note the changes and cron does it.
- Upsert: `INSERT ... ON CONFLICT (the unique key) DO UPDATE`. For EAV values the key is `entity_id, attribute_id, store_id`.
- Ids that you set yourself do not move the sequence of the table. Let the database give them and read them with `RETURNING`.
- Dates are in UTC. `NULL` sorts last. There is no order without `ORDER BY`. Text tells `Abc` from `abc`, except SKU,
  e-mail and similar columns of the type `citext`.

## AI

The module [postgento-search](https://github.com/Genaker/postgento-search) can keep a vector of every product in the same
database (`vector_products`), for recommendations, a chat or RAG. Its README describes the settings and
`SimilarProductsInterface`. Every text goes to an outside AI service and costs money: ask the user before a run over the
whole catalog, and try ten products first.
