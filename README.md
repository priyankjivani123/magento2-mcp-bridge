# Magento 2 Model Context Protocol (MCP) Bridge Module

[![Continuous Integration](https://github.com/priyankjivani123/magento2-mcp-bridge/actions/workflows/ci.yml/badge.svg)](https://github.com/priyankjivani123/magento2-mcp-bridge/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Magento 2](https://img.shields.io/badge/Magento-2.4.x-ff5722.svg)](https://business.adobe.com/products/magento/magento-commerce.html)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.1-777bb4.svg)](https://www.php.net/)

`PriyankJivani_McpBridge` is an enterprise-grade Adobe Commerce / Magento 2 extension that exposes a security-hardened WebAPI dispatch layer for Model Context Protocol (MCP) servers and AI agents.

**Author & Lead Architect:** [Priyank Jivani](https://github.com/priyankjivani123)  
**Companion MCP Server:** [magento2-mcp-server](https://github.com/priyankjivani123/magento2-mcp-server)

---

## Module Capabilities

- **Unified WebAPI Endpoint:** `POST /rest/default/V1/mcp/dispatch` processes 40 MCP tools via a single, strictly typed JSON API contract.
- **Service Contract Architecture:** Operates through Magento 2 core repository interfaces (`ProductRepositoryInterface`, `CategoryRepositoryInterface`, `CustomerRepositoryInterface`, `OrderRepositoryInterface`, `StockRegistryInterface`).
- **Defense-in-Depth Security Engine (`SecurityManager`):**
  - **Secure-by-Default Configuration:** Defaults to `read_only` mode with destructive actions (`allow_destructive`) disabled out of the box.
  - **Granular ACL Hierarchy:** Separate `::read`, `::write`, `::destructive`, and `::diagnostics` ACL resources under `::manage`.
  - **Secondary Bridge Token (`X-MCP-Bridge-Token`):** Constant-time (`hash_equals`) verification against encrypted `api_secret` (with optional fail-closed `require_bridge_token` enforcement).
  - **IP / CIDR Allowlist & Rate Limiting:** Optional IPv4/IPv6 CIDR allowlist and cache-backed per-minute rate limiting per client IP.
  - **Structured Audit Logging:** Redacted JSON-lines audit trail written to `var/log/mcp_audit.log`.
  - **Recursive Config Secret Masking:** Blocks sensitive config subtrees (`payment`, `oauth`, `mcp_bridge`, `admin`, `trans_email`, etc.), masks sensitive keywords recursively, and masks Magento encrypted config values (`0:2:...` / `1:3:...`).
  - **Memory-Safe Log Tailing:** O(1)-memory reverse file tailing with automatic Bearer/password redaction.
- **Dry-Run Simulation:** Mutating actions (`create_product`, `update_product`, `update_product_price`, `delete_product`, `add_order_comment`, `create_customer`, `update_stock`, `create_category`, `clean_cache`) support `dry_run=true` without persisting changes.
- **PHP 8.1 – 8.5 Compatible:** Strict JSON parameter parsing with payload size and depth limits.

---

## Installation via Composer

```bash
composer require priyankjivani/module-mcp-bridge:^1.1
bin/magento module:enable PriyankJivani_McpBridge
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:clean
```

---

## Complete MCP Tool Coverage (40 Actions)

See [MCP-TOOLS.md](MCP-TOOLS.md) for full action documentation and parameters.

- **Discovery:** `magento_list_tools`
- **Catalog:** `magento_list_products`, `magento_get_product`, `magento_search_products`, `magento_create_product`, `magento_update_product`, `magento_update_product_price`, `magento_delete_product`
- **Orders:** `magento_list_orders`, `magento_get_order`, `magento_add_order_comment`
- **Customers:** `magento_list_customers`, `magento_get_customer`, `magento_create_customer`
- **Inventory:** `magento_get_stock`, `magento_update_stock`
- **Categories & CMS:** `magento_get_category`, `magento_get_category_tree`, `magento_create_category`, `magento_list_cms_pages`, `magento_get_cms_page`, `magento_list_cms_blocks`, `magento_get_cms_block`
- **Configuration:** `magento_get_store_config`
- **Diagnostics:** `magento_get_version`, `magento_get_system_health`, `magento_get_php_information`, `magento_get_cache_status`, `magento_clean_cache`, `magento_get_indexer_status`, `magento_get_cron_status`, `magento_get_database_health`, `magento_get_opensearch_health`, `magento_get_redis_health`, `magento_get_store_errors`, `magento_list_modules`, `magento_generate_store_report`
- **Performance & SEO:** `magento_analyze_performance`, `magento_get_product_seo`, `magento_run_seo_audit`

---

## Documentation Index

- [Architecture & Module Design](ARCHITECTURE.md)
- [Complete Tool Catalog & Parameter Schemas](MCP-TOOLS.md)
- [Comprehensive QA Audit & Test Execution Report](QA-REPORT.md)
- [Security Audit & Penetration Testing](SECURITY-AUDIT.md)
- [Performance & Latency Benchmark Report](PERFORMANCE-REPORT.md)
- [Testing & Test Harness Guide](TESTING.md)
- [Troubleshooting & FAQ](TROUBLESHOOTING.md)
- [Changelog & Release Notes](CHANGELOG.md)

---

## License

This module is open-source software licensed under the [MIT License](LICENSE).
