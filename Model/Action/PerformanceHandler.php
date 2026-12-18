<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State as AppState;
use Magento\Indexer\Model\Indexer\CollectionFactory as IndexerCollectionFactory;

class PerformanceHandler
{
    private ScopeConfigInterface $scopeConfig;
    private TypeListInterface $cacheTypeList;
    private IndexerCollectionFactory $indexerCollectionFactory;
    private AppState $appState;
    private DeploymentConfig $deploymentConfig;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        TypeListInterface $cacheTypeList,
        IndexerCollectionFactory $indexerCollectionFactory,
        AppState $appState,
        DeploymentConfig $deploymentConfig
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->cacheTypeList = $cacheTypeList;
        $this->indexerCollectionFactory = $indexerCollectionFactory;
        $this->appState = $appState;
        $this->deploymentConfig = $deploymentConfig;
    }

    public function analyzePerformance(): array
    {
        $findings = [];
        $score = 100;

        // 1. Deploy Mode
        $mode = $this->appState->getMode();
        if ($mode !== AppState::MODE_PRODUCTION) {
            $score -= 10;
            $findings[] = [
                'category' => 'Deploy Mode',
                'severity' => 'WARNING',
                'status' => strtoupper($mode),
                'evidence' => "Store is running in '$mode' mode.",
                'recommendation' => 'Use production mode with compiled DI and deployed static content on live storefronts.',
            ];
        } else {
            $findings[] = [
                'category' => 'Deploy Mode',
                'severity' => 'INFO',
                'status' => 'OPTIMAL',
                'evidence' => 'Store is running in production deploy mode.',
                'recommendation' => 'Maintain compiled DI and static content deployment in CI/CD.',
            ];
        }

        // 2. Full Page Cache & Varnish
        $types = $this->cacheTypeList->getTypes();
        $fpcEnabled = isset($types['full_page']) && (int)$types['full_page']->getStatus() === 1;
        $fpcApp = (int)$this->scopeConfig->getValue('system/full_page_cache/caching_application');
        $fpcTypeLabel = $fpcApp === 2 ? 'Varnish' : 'Built-in';

        if (!$fpcEnabled) {
            $score -= 25;
            $findings[] = [
                'category' => 'Full Page Cache',
                'severity' => 'CRITICAL',
                'status' => 'DISABLED',
                'evidence' => "Full Page Cache is disabled (configured backend: $fpcTypeLabel).",
                'recommendation' => 'Enable full_page cache immediately for storefront TTFB performance.',
            ];
        } else {
            $findings[] = [
                'category' => 'Full Page Cache',
                'severity' => 'INFO',
                'status' => 'OPTIMAL',
                'evidence' => "Full Page Cache enabled using $fpcTypeLabel backend.",
                'recommendation' => $fpcApp === 2 ? 'Varnish FPC active.' : 'Consider Varnish reverse proxy for high-traffic production stores.',
            ];
        }

        // 3. Disabled Cache Types
        $disabled = [];
        foreach ($types as $type) {
            if ((int)$type->getStatus() !== 1) {
                $disabled[] = $type->getId();
            }
        }
        if (!empty($disabled)) {
            $score -= min(20, count($disabled) * 4);
            $findings[] = [
                'category' => 'Cache Types',
                'severity' => 'WARNING',
                'status' => 'DEGRADED',
                'evidence' => 'Disabled cache types: ' . implode(', ', $disabled),
                'recommendation' => 'Enable all Magento cache types in production.',
            ];
        }

        // 4. Indexer Modes & Validity
        $updateOnSave = [];
        $invalid = [];
        foreach ($this->indexerCollectionFactory->create() as $indexer) {
            if ($indexer->getStatus() !== 'valid') {
                $invalid[] = $indexer->getId();
            }
            if (!$indexer->isScheduled()) {
                $updateOnSave[] = $indexer->getId();
            }
        }
        if (!empty($invalid) || !empty($updateOnSave)) {
            if (!empty($invalid)) {
                $score -= 10;
            }
            if (!empty($updateOnSave)) {
                $score -= 5;
            }
            $findings[] = [
                'category' => 'Indexers',
                'severity' => !empty($invalid) ? 'WARNING' : 'INFO',
                'status' => empty($invalid) ? 'SUBOPTIMAL_MODE' : 'INVALID_INDEXERS',
                'evidence' => sprintf(
                    'Invalid indexers: %d (%s); Update-on-Save indexers: %d',
                    count($invalid),
                    empty($invalid) ? 'none' : implode(', ', $invalid),
                    count($updateOnSave)
                ),
                'recommendation' => 'Set indexers to Update by Schedule (mview) and ensure cron keeps all indexers valid.',
            ];
        }

        // 5. PHP OPcache & Redis
        $opcacheEnabled = function_exists('opcache_get_status') && (bool)@opcache_get_status(false);
        $saveComments = (bool)ini_get('opcache.save_comments');
        if (!$opcacheEnabled || !$saveComments) {
            $score -= 15;
            $findings[] = [
                'category' => 'PHP OPcache',
                'severity' => 'WARNING',
                'status' => 'SUBOPTIMAL',
                'evidence' => 'OPcache enabled=' . ($opcacheEnabled ? 'yes' : 'no') . ', save_comments=' . ($saveComments ? '1' : '0'),
                'recommendation' => 'Enable OPcache with opcache.save_comments=1 for Magento DI annotations.',
            ];
        } else {
            $findings[] = [
                'category' => 'PHP OPcache',
                'severity' => 'INFO',
                'status' => 'OPTIMAL',
                'evidence' => 'PHP ' . PHP_VERSION . ' OPcache active with save_comments=1.',
                'recommendation' => 'Keep OPcache memory sized adequately for Magento generated code.',
            ];
        }

        $redisConfigured = is_array($this->deploymentConfig->get('cache/frontend/default/backend_options'));
        $findings[] = [
            'category' => 'Cache Backend',
            'severity' => $redisConfigured ? 'INFO' : 'WARNING',
            'status' => $redisConfigured ? 'REDIS_CONFIGURED' : 'FILE_CACHE',
            'evidence' => $redisConfigured ? 'Redis configured for default cache frontend.' : 'Default cache using local filesystem.',
            'recommendation' => $redisConfigured ? 'Monitor Redis memory and eviction policy.' : 'Configure Redis for default/page_cache and sessions.',
        ];
        if (!$redisConfigured) {
            $score -= 10;
        }

        $score = max(0, $score);
        $rating = match (true) {
            $score >= 90 => 'EXCELLENT',
            $score >= 75 => 'GOOD',
            $score >= 50 => 'FAIR',
            default => 'POOR',
        };

        return [
            'overall_score' => $score,
            'health_rating' => $rating,
            'deploy_mode' => $mode,
            'audit_date' => gmdate('Y-m-d H:i:s'),
            'findings' => $findings,
        ];
    }
}
