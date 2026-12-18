<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

class AuditLogger
{
    private const AUDIT_LOG_FILENAME = 'mcp_audit.log';
    private const SENSITIVE_KEY_PATTERN = '/(password|passphrase|secret|token|key|auth|private|crypt|salt|cert|credential|signature|cvv|ssn|card)/i';
    private const PII_KEY_PATTERN = '/(email|firstname|lastname|telephone|phone|street|postcode|fax)/i';

    private ScopeConfigInterface $scopeConfig;
    private DirectoryList $directoryList;
    private LoggerInterface $logger;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        DirectoryList $directoryList,
        LoggerInterface $logger
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->directoryList = $directoryList;
        $this->logger = $logger;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag('mcp_bridge/general/audit_logging', ScopeInterface::SCOPE_STORE);
    }

    public function log(
        string $action,
        string $securityLevel,
        string $clientIp,
        array $params,
        bool $dryRun,
        bool $confirm,
        bool $success,
        ?string $error,
        float $durationMs
    ): void {
        if (!$this->isEnabled()) {
            return;
        }

        $entry = [
            'timestamp' => gmdate('c'),
            'client_ip' => $clientIp,
            'action' => $action,
            'level' => $securityLevel,
            'dry_run' => $dryRun,
            'confirm' => $confirm,
            'success' => $success,
            'duration_ms' => round($durationMs, 2),
            'params' => $this->redactParams($params),
            'error' => $error !== null ? $this->truncateString($error, 500) : null,
        ];

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL;

        try {
            $logDir = $this->directoryList->getPath(DirectoryList::LOG);
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0750, true);
            }
            $logPath = rtrim($logDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . self::AUDIT_LOG_FILENAME;
            if (@file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX) === false) {
                $this->logger->info('MCP Audit: ' . trim($line));
            }
        } catch (\Throwable $e) {
            $this->logger->warning('MCP AuditLogger write failed: ' . $e->getMessage());
        }
    }

    public function redactParams(array $params): array
    {
        $sanitized = [];
        foreach ($params as $k => $v) {
            $keyStr = (string)$k;
            if (preg_match(self::SENSITIVE_KEY_PATTERN, $keyStr)) {
                $sanitized[$keyStr] = '[REDACTED]';
                continue;
            }
            if (preg_match(self::PII_KEY_PATTERN, $keyStr) && is_string($v)) {
                $sanitized[$keyStr] = $this->maskString($v);
                continue;
            }
            if (is_array($v)) {
                $sanitized[$keyStr] = $this->redactParams($v);
            } elseif (is_string($v)) {
                $sanitized[$keyStr] = $this->truncateString($v, 256);
            } else {
                $sanitized[$keyStr] = $v;
            }
        }
        return $sanitized;
    }

    private function maskString(string $value): string
    {
        $len = strlen($value);
        if ($len <= 2) {
            return str_repeat('*', $len);
        }
        return substr($value, 0, 2) . str_repeat('*', min(8, $len - 2));
    }

    private function truncateString(string $value, int $maxLen): string
    {
        if (strlen($value) <= $maxLen) {
            return $value;
        }
        return substr($value, 0, $maxLen) . '...[TRUNCATED]';
    }
}
