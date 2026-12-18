<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model;

use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use PriyankJivani\McpBridge\Api\Data\McpRequestInterface;
use PriyankJivani\McpBridge\Api\Data\McpResponseInterface;
use PriyankJivani\McpBridge\Api\McpDispatcherInterface;
use PriyankJivani\McpBridge\Model\Action\CategoryHandler;
use PriyankJivani\McpBridge\Model\Action\CmsHandler;
use PriyankJivani\McpBridge\Model\Action\ConfigHandler;
use PriyankJivani\McpBridge\Model\Action\CustomerHandler;
use PriyankJivani\McpBridge\Model\Action\DevToolsHandler;
use PriyankJivani\McpBridge\Model\Action\InventoryHandler;
use PriyankJivani\McpBridge\Model\Action\OrderHandler;
use PriyankJivani\McpBridge\Model\Action\PerformanceHandler;
use PriyankJivani\McpBridge\Model\Action\ProductHandler;
use PriyankJivani\McpBridge\Model\Action\SeoHandler;
use PriyankJivani\McpBridge\Model\Data\McpResponseFactory;
use Psr\Log\LoggerInterface;

class McpDispatcher implements McpDispatcherInterface
{
    private SecurityManager $securityManager;
    private AuditLogger $auditLogger;
    private LoggerInterface $logger;
    private McpResponseFactory $responseFactory;
    private ProductHandler $productHandler;
    private OrderHandler $orderHandler;
    private CustomerHandler $customerHandler;
    private InventoryHandler $inventoryHandler;
    private CategoryHandler $categoryHandler;
    private CmsHandler $cmsHandler;
    private ConfigHandler $configHandler;
    private DevToolsHandler $devToolsHandler;
    private PerformanceHandler $performanceHandler;
    private SeoHandler $seoHandler;

    public function __construct(
        SecurityManager $securityManager,
        AuditLogger $auditLogger,
        LoggerInterface $logger,
        McpResponseFactory $responseFactory,
        ProductHandler $productHandler,
        OrderHandler $orderHandler,
        CustomerHandler $customerHandler,
        InventoryHandler $inventoryHandler,
        CategoryHandler $categoryHandler,
        CmsHandler $cmsHandler,
        ConfigHandler $configHandler,
        DevToolsHandler $devToolsHandler,
        PerformanceHandler $performanceHandler,
        SeoHandler $seoHandler
    ) {
        $this->securityManager = $securityManager;
        $this->auditLogger = $auditLogger;
        $this->logger = $logger;
        $this->responseFactory = $responseFactory;
        $this->productHandler = $productHandler;
        $this->orderHandler = $orderHandler;
        $this->customerHandler = $customerHandler;
        $this->inventoryHandler = $inventoryHandler;
        $this->categoryHandler = $categoryHandler;
        $this->cmsHandler = $cmsHandler;
        $this->configHandler = $configHandler;
        $this->devToolsHandler = $devToolsHandler;
        $this->performanceHandler = $performanceHandler;
        $this->seoHandler = $seoHandler;
    }

    public function dispatch(McpRequestInterface $request): McpResponseInterface
    {
        $startTime = microtime(true);
        $action = $request->getAction();
        $dryRun = $request->isDryRun();
        $confirm = $request->isConfirm();
        $params = [];
        $clientIp = $this->securityManager->getClientIp();
        $level = $this->securityManager->getActionLevel($action);

        /** @var McpResponseInterface $response */
        $response = $this->responseFactory->create();
        $response->setAction($action);

        $success = false;
        $errorMessage = null;

        try {
            $params = $request->getParsedParams();
            $this->securityManager->validateExecution($action, $dryRun, $confirm);
            $maskPii = $this->securityManager->isPiiMaskingEnabled();

            $result = match ($action) {
                // Bridge Self-Discovery
                'magento_list_tools' => $this->listTools(),

                // Product
                'magento_list_products' => $this->productHandler->listProducts($params),
                'magento_get_product' => $this->productHandler->getProduct($params),
                'magento_search_products' => $this->productHandler->searchProducts($params),
                'magento_create_product' => $this->productHandler->createProduct($params, $dryRun),
                'magento_update_product' => $this->productHandler->updateProduct($params, $dryRun),
                'magento_update_product_price' => $this->productHandler->updatePrice($params, $dryRun),
                'magento_delete_product' => $this->productHandler->deleteProduct($params, $confirm, $dryRun),

                // Order
                'magento_list_orders' => $this->orderHandler->listOrders($params, $maskPii),
                'magento_get_order' => $this->orderHandler->getOrder($params, $maskPii),
                'magento_add_order_comment' => $this->orderHandler->addComment($params, $dryRun),

                // Customer
                'magento_list_customers' => $this->customerHandler->listCustomers($params, $maskPii),
                'magento_get_customer' => $this->customerHandler->getCustomer($params, $maskPii),
                'magento_create_customer' => $this->customerHandler->createCustomer($params, $dryRun),

                // Inventory
                'magento_get_stock' => $this->inventoryHandler->getStock($params),
                'magento_update_stock' => $this->inventoryHandler->updateStock($params, $dryRun),

                // Category
                'magento_get_category' => $this->categoryHandler->getCategory($params),
                'magento_get_category_tree' => $this->categoryHandler->getCategoryTree($params),
                'magento_create_category' => $this->categoryHandler->createCategory($params, $dryRun),

                // CMS
                'magento_list_cms_pages' => $this->cmsHandler->listCmsPages($params),
                'magento_get_cms_page' => $this->cmsHandler->getCmsPage($params),
                'magento_list_cms_blocks' => $this->cmsHandler->listCmsBlocks($params),
                'magento_get_cms_block' => $this->cmsHandler->getCmsBlock($params),

                // Store Configuration
                'magento_get_store_config' => $this->configHandler->getStoreConfig($params),

                // Developer Tools & Diagnostics
                'magento_get_version' => $this->devToolsHandler->getVersion(),
                'magento_get_system_health' => $this->devToolsHandler->getSystemHealth(),
                'magento_get_php_information' => $this->devToolsHandler->getPhpInformation(),
                'magento_get_cache_status' => $this->devToolsHandler->getCacheStatus(),
                'magento_flush_cache', 'magento_clean_cache' => $this->devToolsHandler->cleanCache($params, $dryRun),
                'magento_get_indexer_status' => $this->devToolsHandler->getIndexerStatus(),
                'magento_get_cron_status' => $this->devToolsHandler->getCronStatus(),
                'magento_get_database_health' => $this->devToolsHandler->getDatabaseHealth(),
                'magento_get_opensearch_health' => $this->devToolsHandler->getOpensearchHealth(),
                'magento_get_redis_health' => $this->devToolsHandler->getRedisHealth(),
                'magento_get_store_errors' => $this->devToolsHandler->getStoreErrors($params),
                'magento_list_modules' => $this->devToolsHandler->listModules($params),
                'magento_generate_store_report' => $this->devToolsHandler->generateStoreReport(),

                // Performance & SEO
                'magento_analyze_performance' => $this->performanceHandler->analyzePerformance(),
                'magento_get_product_seo' => $this->seoHandler->getProductSeo($params),
                'magento_run_seo_audit' => $this->seoHandler->runSeoAudit(),

                default => throw new \InvalidArgumentException("Unsupported MCP action: $action"),
            };

            $success = true;
            $response->setSuccess(true);
            $response->setResult(is_array($result) ? json_encode($result, JSON_UNESCAPED_SLASHES) : (string)$result);
        } catch (AuthorizationException $e) {
            $errorMessage = $e->getMessage();
            $durationMs = round((microtime(true) - $startTime) * 1000, 2);
            $this->auditLogger->log($action, $level, $clientIp, $params, $dryRun, $confirm, false, $errorMessage, $durationMs);
            throw $e;
        } catch (\InvalidArgumentException | NoSuchEntityException | LocalizedException $e) {
            $errorMessage = $e->getMessage();
            $response->setSuccess(false);
            $response->setError($errorMessage);
        } catch (\Throwable $e) {
            $this->logger->error('MCP Bridge unexpected error', [
                'action' => $action,
                'exception' => $e->getMessage(),
            ]);
            $errorMessage = 'Internal bridge error occurred. Check Magento logs for details.';
            $response->setSuccess(false);
            $response->setError($errorMessage);
        }

        $durationMs = round((microtime(true) - $startTime) * 1000, 2);
        $response->setExecutionTimeMs($durationMs);
        $this->auditLogger->log($action, $level, $clientIp, $params, $dryRun, $confirm, $success, $errorMessage, $durationMs);

        return $response;
    }

    public function ping(): array
    {
        return [
            'status' => $this->securityManager->isBridgeEnabled() ? 'OK' : 'DISABLED',
            'timestamp' => gmdate('c'),
        ];
    }

    private function listTools(): array
    {
        $tools = [];
        foreach ($this->securityManager->getSupportedActions() as $name => $level) {
            $tools[] = [
                'action' => $name,
                'security_level' => $level,
            ];
        }

        return [
            'bridge_version' => DevToolsHandler::BRIDGE_VERSION,
            'mode' => $this->securityManager->isReadOnlyMode() ? 'read_only' : 'read_write',
            'destructive_allowed' => $this->securityManager->isDestructiveAllowed(),
            'total_tools' => count($tools),
            'tools' => $tools,
        ];
    }
}
