# Security Policy

## Security Controls in `PriyankJivani_McpBridge` (`v1.1.0+`)

- **Secure by Default:** Defaults to `read_only` mode with `allow_destructive` disabled.
- **Granular ACL Enforcement:** Separate `::read`, `::write`, `::destructive`, and `::diagnostics` permissions under `PriyankJivani_McpBridge::manage`.
- **Optional Secondary Token (`X-MCP-Bridge-Token`):** Constant-time validation against encrypted `mcp_bridge/general/api_secret` (with fail-closed `require_bridge_token` option).
- **IP Allowlisting & Rate Limiting:** Optional CIDR allowlist and per-minute rate limiting per client IP.
- **Audit Logging & Secret Redaction:** Structured JSON-lines audit logs in `var/log/mcp_audit.log`, recursive config secret masking, and Bearer/password log redaction.

## Recommended Production Hardening

1. Create a dedicated Magento Integration with minimal required ACL resources (`PriyankJivani_McpBridge::read` for read-only agents).
2. Enable `require_bridge_token=1` and configure a strong random `api_secret` for `X-MCP-Bridge-Token`.
3. Restrict `allowed_ips` to your MCP server / VPN / bastion IP or CIDR block.
4. Keep `mode=read_only` and `allow_destructive=0` unless write or delete automation is explicitly required.
5. Enforce TLS 1.2/1.3 and rotate Integration / Admin tokens regularly.

## Reporting a Vulnerability

If you discover a security vulnerability within **PriyankJivani_McpBridge**, please **DO NOT** create a public issue.

Instead, please send an email with vulnerability details, reproduction steps, and impact assessment to:
**priyankjivani48@gmail.com**

We will acknowledge receipt within 24 hours and provide an estimated timeline for remediation.
