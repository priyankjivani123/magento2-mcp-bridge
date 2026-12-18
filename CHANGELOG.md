# Changelog

All notable changes to `priyankjivani/module-mcp-bridge` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [1.1.0] - 2026-12-18

### Security
- **Secure-by-Default Configuration:** Changed default `mcp_bridge/general/mode` to `read_only` and added `allow_destructive` toggle (default `0`).
- **Secondary Header Authentication (`X-MCP-Bridge-Token`):** Enforced constant-time (`hash_equals`) validation against `mcp_bridge/general/api_secret` (decrypting Magento encrypted configs safely), plus optional fail-closed `require_bridge_token` setting.
- **Granular ACL Hierarchy:** Split `PriyankJivani_McpBridge::manage` into child resources (`::read`, `::write`, `::destructive`, `::diagnostics`) enforced in `SecurityManager`.
- **IP / CIDR Allowlist & Rate Limiting:** Added `allowed_ips` (IPv4/IPv6 CIDR matching) and cache-backed `rate_limit_per_minute` controls.
- **Structured Audit Logging:** Implemented `AuditLogger` writing JSON-line audit records (with redacted secrets and masked PII) to `var/log/mcp_audit.log`.
- **Config Secret Masking Hardening:** Blocked sensitive config subtrees (`payment`, `oauth`, `mcp_bridge`, `admin`, `trans_email`, etc.), recursively sanitized nested arrays, and masked Magento encrypted values (`0:2:...` / `1:3:...`).
- **Anonymous Ping Hardening:** Removed module name and version fingerprinting from `/V1/mcp/ping` response.
- **Optional Customer PII Masking:** Added `mask_customer_pii` setting for order/customer read responses.
- **Strict JSON Request Parsing:** `McpRequest::getParsedParams()` now rejects malformed JSON, non-array JSON, excessive nesting (>16), and oversized payloads (>64 KB) instead of silently returning `[]`.
- **Error Sanitization & Registry Isolation:** `McpDispatcher` propagates `AuthorizationException` (HTTP 401/403) and masks internal `\Throwable` details; `ProductHandler::deleteProduct()` unregisters `isSecureArea` in `finally` and honors `dry_run=true` even when `confirm=true`.
- **Log Redaction & Documentation Hygiene:** `DevToolsHandler::getStoreErrors()` redacts Bearer tokens/passwords and enforces an explicit log filename allowlist; removed hardcoded demo credentials from `README.md`.

### Fixed
- **1.1 GB Log OOM Fix:** Replaced `file()` in `DevToolsHandler::getStoreErrors()` with an O(1)-memory reverse chunked file tailer.
- **Live Magento Diagnostics:** Replaced hardcoded version (`2.4.9`), OpenSearch/Redis endpoints, `generateStoreReport()`, `analyzePerformance()`, and `runSeoAudit()` values with live Magento metadata, config, DB, indexer, cache, and service checks.
- **Inventory & Price Safety:** `InventoryHandler::updateStock()` preserves existing `qty` when `qty` is omitted; `ProductHandler::updatePrice()` requires `price` or `special_price` instead of defaulting `price` to `0`; `OrderHandler::addComment()` supports `dry_run` and validates order state statuses.
- **SearchCriteria Isolation:** Replaced singleton `SearchCriteriaBuilder` injections with `SearchCriteriaBuilderFactory` across handlers and added OR filtering (`name` or `sku`) in `searchProducts()`.

### Added
- `magento_list_tools` discovery action (`READ_ONLY`).
- Expanded PHPUnit test suite (24 tests, 65 assertions) covering `SecurityManager`, `ConfigHandler`, `AuditLogger`, `DevToolsHandler`, and `McpRequest`/`McpResponse`.

---

## [1.0.4] - 2026-11-17

### Security
- **Admin Authentication Hardening**: Completely removed experimental auto-login plugin and admin session interceptors (`Plugin/AutoLoginPlugin.php`, `Plugin/AdminSessionInfoPlugin.php`, `Plugin/AdminSessionManagerPlugin.php`, and `etc/adminhtml/di.xml`).
- Restored standard Magento 2 Admin credential authentication (`Magento\Backend\Controller\Adminhtml\Auth\Login`), ensuring nobody can bypass the admin login screen without valid admin credentials.
- Retained native Magento 2 core concurrent admin login support via standard configuration (`admin/security/admin_account_sharing`).

### Fixed
- Fixed PHPUnit test `McpDataTest::testRequestDataModel` to serialize parameter arrays as JSON strings matching strict typing in `McpRequest::setParams()`.
- Verified 100% test pass rate across all 59 MCP validation scenarios and PHPUnit unit tests.

---

## [1.0.3] - 2026-11-09

### Added
- Expanded bridge actions to 39 enterprise-grade tools.
- Added `magento_create_product` and `magento_update_product` with automatic secure area registration.
- Added `magento_get_category_tree` and `magento_create_category`.
- Added `magento_create_customer`.
- Added `magento_list_cms_pages` and `magento_list_cms_blocks`.
- Added full diagnostic handlers: cache type status, cache cleaning, indexer status, cron schedule inspector, database health, OpenSearch cluster health, Redis latency, and error log retrieval.
- Added complete documentation suite: `TESTING.md`, `QA-REPORT.md`, `SECURITY-AUDIT.md`, `PERFORMANCE-REPORT.md`, `MCP-TOOLS.md`, `ARCHITECTURE.md`, `TROUBLESHOOTING.md`.

### Fixed
- Fixed PHP 8.5 `settype()` type processor error by passing JSON-encoded strings for parameter data transfers.
- Fixed PHP 8.5 `curl_close()` deprecation in `DevToolsHandler`.
- Added multi-session concurrent admin login plugin to prevent session eviction.
- Ensured `isSecureArea` registry setting is applied during entity deletions in WebAPI.

---

## [1.0.2] - 2026-11-09

### Added
- Multi-session concurrency plugins for admin sessions.
- Dedicated 10-year admin JWT token generation support.

---

## [1.0.1] - 2026-11-09

### Added
- SecurityManager action permission levels (`READ_ONLY`, `WRITE`, `DESTRUCTIVE`).
- Dry-run simulation support for price updates and inventory updates.

---

## [1.0.0] - 2026-11-09

### Added
- Initial release of Magento MCP Bridge extension for Adobe Commerce / Magento 2.
- WebAPI dispatch endpoint `/rest/default/V1/mcp/dispatch`.
