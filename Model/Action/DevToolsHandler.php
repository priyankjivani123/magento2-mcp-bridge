<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Framework\App\Cache\Frontend\Pool as CacheFrontendPool;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Indexer\Model\Indexer\CollectionFactory as IndexerCollectionFactory;

class DevToolsHandler
{
    public const BRIDGE_VERSION = '1.1.0';
    private const ALLOWED_LOG_FILES = ['system.log', 'exception.log', 'debug.log', 'mcp_audit.log'];
    private const MAX_LOG_LINES = 200;

    private TypeListInterface $cacheTypeList;
    private CacheFrontendPool $cacheFrontendPool;
    private IndexerCollectionFactory $indexerCollectionFactory;
    private ResourceConnection $resourceConnection;
    private ModuleListInterface $moduleList;
    private DirectoryList $directoryList;
    private ProductMetadataInterface $productMetadata;
    private ScopeConfigInterface $scopeConfig;
    private DeploymentConfig $deploymentConfig;

    public function __construct(
        TypeListInterface $cacheTypeList,
        CacheFrontendPool $cacheFrontendPool,
        IndexerCollectionFactory $indexerCollectionFactory,
        ResourceConnection $resourceConnection,
        ModuleListInterface $moduleList,
        DirectoryList $directoryList,
        ProductMetadataInterface $productMetadata,
        ScopeConfigInterface $scopeConfig,
        DeploymentConfig $deploymentConfig
    ) {
        $this->cacheTypeList = $cacheTypeList;
        $this->cacheFrontendPool = $cacheFrontendPool;
        $this->indexerCollectionFactory = $indexerCollectionFactory;
        $this->resourceConnection = $resourceConnection;
        $this->moduleList = $moduleList;
        $this->directoryList = $directoryList;
        $this->productMetadata = $productMetadata;
        $this->scopeConfig = $scopeConfig;
        $this->deploymentConfig = $deploymentConfig;
    }

    public function getVersion(): array
    {
        return [
            'magento_edition' => $this->productMetadata->getEdition(),
            'magento_version' => $this->productMetadata->getVersion(),
            'mcp_bridge_version' => self::BRIDGE_VERSION,
            'php_version' => PHP_VERSION,
            'server_os' => PHP_OS,
            'protocol_version' => '2024-11-05',
        ];
    }

    public function getSystemHealth(): array
    {
        $freeBytes = @disk_free_space('/');
        $diskFreeGb = $freeBytes !== false ? round($freeBytes / 1024 / 1024 / 1024, 2) : null;
        $opcacheEnabled = function_exists('opcache_get_status') ? (bool)@opcache_get_status(false) : false;

        $status = 'HEALTHY';
        if ($diskFreeGb !== null && $diskFreeGb < 2.0) {
            $status = 'WARNING_LOW_DISK';
        }

        return [
            'php_memory_limit' => (string)ini_get('memory_limit'),
            'max_execution_time' => (string)ini_get('max_execution_time'),
            'opcache_enabled' => $opcacheEnabled,
            'disk_free_gb' => $diskFreeGb,
            'status' => $status,
            'checked_at' => gmdate('c'),
        ];
    }

    public function getPhpInformation(): array
    {
        return [
            'php_version' => PHP_VERSION,
            'loaded_extensions_count' => count(get_loaded_extensions()),
            'upload_max_filesize' => (string)ini_get('upload_max_filesize'),
            'post_max_size' => (string)ini_get('post_max_size'),
            'default_timezone' => date_default_timezone_get(),
            'opcache_save_comments' => (bool)ini_get('opcache.save_comments'),
            'jit_enabled' => (bool)(ini_get('opcache.jit') && ini_get('opcache.jit_buffer_size') !== '0'),
        ];
    }

    public function getCacheStatus(): array
    {
        $types = [];
        $enabledCount = 0;
        foreach ($this->cacheTypeList->getTypes() as $type) {
            $isEnabled = (int)$type->getStatus() === 1;
            if ($isEnabled) {
                $enabledCount++;
            }
            $types[$type->getId()] = [
                'name' => (string)$type->getCacheType(),
                'description' => (string)$type->getDescription(),
                'status' => $isEnabled ? 'ENABLED' : 'DISABLED',
            ];
        }

        return [
            'total_caches' => count($types),
            'enabled_caches' => $enabledCount,
            'disabled_caches' => count($types) - $enabledCount,
            'caches' => $types,
        ];
    }

    public function cleanCache(array $params, bool $dryRun = false): array
    {
        $typesToClean = $params['types'] ?? [];
        if (is_string($typesToClean)) {
            $typesToClean = array_values(array_filter(array_map('trim', explode(',', $typesToClean))));
        } elseif (!is_array($typesToClean)) {
            throw new \InvalidArgumentException('types must be an array or comma-separated string.');
        }

        $allTypes = array_keys($this->cacheTypeList->getTypes());
        foreach ($typesToClean as $code) {
            if (!in_array((string)$code, $allTypes, true)) {
                throw new \InvalidArgumentException("Unknown cache type: $code");
            }
        }

        if ($dryRun) {
            return [
                'dry_run' => true,
                'target_caches' => empty($typesToClean) ? 'ALL' : $typesToClean,
                'message' => 'Cache clean simulated successfully.',
            ];
        }

        $cleaned = [];
        if (empty($typesToClean)) {
            foreach ($allTypes as $code) {
                $this->cacheTypeList->cleanType($code);
                $cleaned[] = $code;
            }
            foreach ($this->cacheFrontendPool as $frontend) {
                $frontend->getBackend()->clean();
            }
        } else {
            foreach ($typesToClean as $code) {
                $codeStr = (string)$code;
                $this->cacheTypeList->cleanType($codeStr);
                $cleaned[] = $codeStr;
            }
        }

        return [
            'success' => true,
            'cleaned_types' => $cleaned,
            'timestamp' => gmdate('c'),
        ];
    }

    public function getIndexerStatus(): array
    {
        $indexers = [];
        $invalidCount = 0;
        $coll = $this->indexerCollectionFactory->create();

        foreach ($coll as $indexer) {
            $status = (string)$indexer->getStatus();
            if ($status !== 'valid') {
                $invalidCount++;
            }
            $indexers[$indexer->getId()] = [
                'title' => (string)$indexer->getTitle(),
                'status' => $status,
                'is_scheduled' => (bool)$indexer->isScheduled(),
                'latest_updated' => $indexer->getLatestUpdated(),
            ];
        }

        return [
            'total_indexers' => count($indexers),
            'invalid_indexers' => $invalidCount,
            'indexers' => $indexers,
        ];
    }

    public function getCronStatus(): array
    {
        $conn = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('cron_schedule');

        $rows = $conn->fetchAll(
            $conn->select()
                ->from($table)
                ->order('schedule_id DESC')
                ->limit(15)
        );

        $recent = [];
        $statusCounts = ['success' => 0, 'error' => 0, 'missed' => 0, 'running' => 0, 'pending' => 0];
        foreach ($rows as $r) {
            $st = (string)$r['status'];
            if (isset($statusCounts[$st])) {
                $statusCounts[$st]++;
            }
            $recent[] = [
                'schedule_id' => (int)$r['schedule_id'],
                'job_code' => $r['job_code'],
                'status' => $st,
                'scheduled_at' => $r['scheduled_at'],
                'executed_at' => $r['executed_at'],
                'finished_at' => $r['finished_at'],
            ];
        }

        return [
            'cron_engine' => 'Magento Cron Scheduler',
            'schedule_count' => count($recent),
            'recent_status_summary' => $statusCounts,
            'recent_jobs' => $recent,
        ];
    }

    public function getDatabaseHealth(): array
    {
        $conn = $this->resourceConnection->getConnection();
        $uptimeRow = $conn->fetchRow("SHOW STATUS LIKE 'Uptime'");
        $threadsRow = $conn->fetchRow("SHOW STATUS LIKE 'Threads_connected'");
        $version = (string)$conn->fetchOne('SELECT VERSION()');
        $tables = $conn->fetchCol('SHOW TABLES');

        return [
            'status' => 'CONNECTED',
            'server_version' => $version,
            'uptime_seconds' => (int)($uptimeRow['Value'] ?? 0),
            'threads_connected' => (int)($threadsRow['Value'] ?? 0),
            'total_tables' => count($tables),
            'connection_name' => 'default',
        ];
    }

    public function getOpensearchHealth(): array
    {
        $engine = (string)($this->scopeConfig->getValue('catalog/search/engine') ?: 'opensearch');
        if ($engine === 'mysql') {
            return [
                'status' => 'NOT_CONFIGURED',
                'engine' => $engine,
                'message' => 'Store search engine is set to MySQL.',
            ];
        }

        $prefix = str_starts_with($engine, 'elasticsearch') ? $engine : 'opensearch';
        $host = trim((string)($this->scopeConfig->getValue("catalog/search/{$prefix}_server_hostname") ?: '127.0.0.1'));
        $port = (int)($this->scopeConfig->getValue("catalog/search/{$prefix}_server_port") ?: 9200);
        $useHttps = $this->scopeConfig->isSetFlag("catalog/search/{$prefix}_enable_auth");

        if ($host === '' || preg_match('/[^a-zA-Z0-9.\-:]/', $host)) {
            $host = '127.0.0.1';
        }
        if ($port <= 0 || $port > 65535) {
            $port = 9200;
        }

        $scheme = $useHttps ? 'https' : 'http';
        $url = sprintf('%s://%s:%d', $scheme, $host, $port);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $data = is_string($res) ? (json_decode($res, true) ?: []) : [];

        return [
            'status' => $code === 200 ? 'ONLINE' : 'UNREACHABLE',
            'engine' => $engine,
            'host' => $host,
            'port' => $port,
            'http_code' => $code,
            'cluster_name' => $data['cluster_name'] ?? null,
            'version' => $data['version']['number'] ?? null,
        ];
    }

    public function getRedisHealth(): array
    {
        $defaultRedis = $this->deploymentConfig->get('cache/frontend/default/backend_options');
        $sessionRedis = $this->deploymentConfig->get('session/redis');

        $targets = [];
        if (is_array($defaultRedis) && !empty($defaultRedis['server'])) {
            $targets['default_cache'] = [
                'host' => (string)$defaultRedis['server'],
                'port' => (int)($defaultRedis['port'] ?? 6379),
                'password' => (string)($defaultRedis['password'] ?? ''),
            ];
        }
        if (is_array($sessionRedis) && !empty($sessionRedis['host'])) {
            $targets['session'] = [
                'host' => (string)$sessionRedis['host'],
                'port' => (int)($sessionRedis['port'] ?? 6379),
                'password' => (string)($sessionRedis['password'] ?? ''),
            ];
        }

        if (empty($targets)) {
            return [
                'configured' => false,
                'connected' => false,
                'status' => 'NOT_CONFIGURED',
            ];
        }

        $instances = [];
        $allConnected = true;
        foreach ($targets as $label => $cfg) {
            $connected = $this->pingRedisInstance($cfg['host'], $cfg['port'], $cfg['password']);
            if (!$connected) {
                $allConnected = false;
            }
            $instances[$label] = [
                'host' => $cfg['host'],
                'port' => $cfg['port'],
                'connected' => $connected,
                'status' => $connected ? 'HEALTHY' : 'UNAVAILABLE',
            ];
        }

        $primary = $instances['default_cache'] ?? reset($instances);
        return [
            'configured' => true,
            'host' => $primary['host'],
            'port' => $primary['port'],
            'connected' => $allConnected,
            'status' => $allConnected ? 'HEALTHY' : 'UNAVAILABLE',
            'instances' => $instances,
        ];
    }

    public function getStoreErrors(array $params): array
    {
        $requestedFile = basename((string)($params['file'] ?? 'system.log'));
        if (!in_array($requestedFile, self::ALLOWED_LOG_FILES, true)) {
            throw new \InvalidArgumentException(
                'Unsupported log file. Allowed files: ' . implode(', ', self::ALLOWED_LOG_FILES)
            );
        }

        $lineLimit = max(1, min((int)($params['lines'] ?? 25), self::MAX_LOG_LINES));
        $logDir = $this->directoryList->getPath(DirectoryList::LOG);
        $fullPath = rtrim($logDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $requestedFile;

        $exists = is_file($fullPath) && is_readable($fullPath);
        $lines = $exists ? $this->tailFileLines($fullPath, $lineLimit) : [];
        $redacted = array_map([$this, 'redactLogLine'], $lines);

        return [
            'log_file' => $requestedFile,
            'file_exists' => $exists,
            'file_size_bytes' => $exists ? (int)@filesize($fullPath) : 0,
            'recent_lines_count' => count($redacted),
            'entries' => $redacted,
        ];
    }

    public function listModules(array $params = []): array
    {
        $modules = $this->moduleList->getNames();
        sort($modules);

        $filter = trim((string)($params['filter'] ?? ''));
        if ($filter !== '') {
            $modules = array_values(array_filter(
                $modules,
                static fn(string $name): bool => stripos($name, $filter) !== false
            ));
        }

        $limit = max(1, min((int)($params['limit'] ?? 50), 200));

        return [
            'total_modules' => count($modules),
            'bridge_installed' => in_array('PriyankJivani_McpBridge', $this->moduleList->getNames(), true),
            'modules' => array_slice($modules, 0, $limit),
        ];
    }

    public function generateStoreReport(): array
    {
        $version = $this->getVersion();
        $system = $this->getSystemHealth();
        $caches = $this->getCacheStatus();
        $indexers = $this->getIndexerStatus();
        $cron = $this->getCronStatus();
        $db = $this->getDatabaseHealth();
        $opensearch = $this->getOpensearchHealth();
        $redis = $this->getRedisHealth();

        $score = 100;
        if (($caches['disabled_caches'] ?? 0) > 0) {
            $score -= min(25, (int)$caches['disabled_caches'] * 5);
        }
        if (($indexers['invalid_indexers'] ?? 0) > 0) {
            $score -= min(20, (int)$indexers['invalid_indexers'] * 5);
        }
        if (($cron['recent_status_summary']['error'] ?? 0) > 0) {
            $score -= 10;
        }
        if (($opensearch['status'] ?? '') === 'UNREACHABLE') {
            $score -= 20;
        }
        if (($redis['status'] ?? '') === 'UNAVAILABLE') {
            $score -= 15;
        }
        if ($system['status'] !== 'HEALTHY') {
            $score -= 15;
        }
        $score = max(0, $score);

        $overallStatus = match (true) {
            $score >= 90 => 'OPTIMAL',
            $score >= 70 => 'DEGRADED',
            default => 'CRITICAL',
        };

        return [
            'platform' => $version['magento_edition'] . ' ' . $version['magento_version'],
            'bridge' => 'PriyankJivani_McpBridge v' . self::BRIDGE_VERSION,
            'health_score' => $score,
            'system_status' => $overallStatus,
            'database' => $db['status'],
            'opensearch' => $opensearch['status'],
            'redis' => $redis['status'],
            'cron_recent_errors' => $cron['recent_status_summary']['error'] ?? 0,
            'caches_enabled' => $caches['enabled_caches'] . '/' . $caches['total_caches'],
            'invalid_indexers' => $indexers['invalid_indexers'],
            'disk_free_gb' => $system['disk_free_gb'],
            'timestamp' => gmdate('c'),
        ];
    }

    private function pingRedisInstance(string $host, int $port, string $password): bool
    {
        if (preg_match('/[^a-zA-Z0-9.\-:\/]/', $host) || $port <= 0 || $port > 65535) {
            return false;
        }

        $fp = @fsockopen($host, $port, $errno, $errstr, 2.0);
        if (!$fp) {
            return false;
        }

        stream_set_timeout($fp, 2);
        try {
            if ($password !== '') {
                $authCmd = sprintf("*2\r\n\$4\r\nAUTH\r\n\$%d\r\n%s\r\n", strlen($password), $password);
                fwrite($fp, $authCmd);
                $authResp = fgets($fp);
                if ($authResp === false || !str_starts_with(trim($authResp), '+OK')) {
                    return false;
                }
            }
            fwrite($fp, "PING\r\n");
            $response = fgets($fp);
            return trim((string)$response) === '+PONG';
        } finally {
            fclose($fp);
        }
    }

    private function tailFileLines(string $path, int $maxLines): array
    {
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return [];
        }

        try {
            fseek($fp, 0, SEEK_END);
            $pos = ftell($fp);
            if ($pos === false || $pos === 0) {
                return [];
            }

            $chunkSize = 8192;
            $buffer = '';
            $lineCount = 0;

            while ($pos > 0 && $lineCount <= $maxLines) {
                $read = min($chunkSize, $pos);
                $pos -= $read;
                fseek($fp, $pos, SEEK_SET);
                $chunk = fread($fp, $read);
                if ($chunk === false) {
                    break;
                }
                $buffer = $chunk . $buffer;
                $lineCount = substr_count($buffer, "\n");
            }

            $lines = preg_split("/\r\n|\n|\r/", $buffer) ?: [];
            $lines = array_values(array_filter($lines, static fn(string $line): bool => $line !== ''));
            return array_slice($lines, -$maxLines);
        } finally {
            fclose($fp);
        }
    }

    private function redactLogLine(string $line): string
    {
        $patterns = [
            '/(Authorization:\s*Bearer\s+)[^\s"\']+/i' => '$1[REDACTED]',
            '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i' => '$1[REDACTED]',
            '/((?:password|passwd|secret|token|api_key|access_key)\s*[=:]\s*["\']?)[^\s"\',;&]+/i' => '$1[REDACTED]',
            '/(mysql:\/\/[^:]+:)[^@]+(@)/i' => '$1[REDACTED]$2',
        ];
        $redacted = preg_replace(array_keys($patterns), array_values($patterns), $line);
        return is_string($redacted) ? $redacted : $line;
    }
}
