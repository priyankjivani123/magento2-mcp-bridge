<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;

class SeoHandler
{
    private ProductRepositoryInterface $productRepository;
    private ScopeConfigInterface $scopeConfig;
    private ResourceConnection $resourceConnection;
    private ProductCollectionFactory $productCollectionFactory;

    public function __construct(
        ProductRepositoryInterface $productRepository,
        ScopeConfigInterface $scopeConfig,
        ResourceConnection $resourceConnection,
        ProductCollectionFactory $productCollectionFactory
    ) {
        $this->productRepository = $productRepository;
        $this->scopeConfig = $scopeConfig;
        $this->resourceConnection = $resourceConnection;
        $this->productCollectionFactory = $productCollectionFactory;
    }

    public function getProductSeo(array $params): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        $product = $this->productRepository->get($sku);
        $effectiveTitle = (string)($product->getMetaTitle() ?: $product->getName());
        $metaDescription = (string)($product->getMetaDescription() ?? '');

        return [
            'sku' => $sku,
            'url_key' => $product->getUrlKey(),
            'meta_title' => $effectiveTitle,
            'meta_keyword' => $product->getMetaKeyword(),
            'meta_description' => $product->getMetaDescription(),
            'has_meta_title' => !empty($product->getMetaTitle()),
            'has_meta_description' => $metaDescription !== '',
            'title_length' => mb_strlen($effectiveTitle),
            'description_length' => mb_strlen($metaDescription),
        ];
    }

    public function runSeoAudit(): array
    {
        $canonicalProducts = $this->scopeConfig->isSetFlag('catalog/seo/product_canonical_tag', ScopeInterface::SCOPE_STORE);
        $canonicalCategories = $this->scopeConfig->isSetFlag('catalog/seo/category_canonical_tag', ScopeInterface::SCOPE_STORE);
        $searchRobots = (string)$this->scopeConfig->getValue('design/search_engine_robots/default_robots', ScopeInterface::SCOPE_STORE);

        $conn = $this->resourceConnection->getConnection();
        $sitemapTable = $this->resourceConnection->getTableName('sitemap');
        $sitemapCount = 0;
        $latestSitemapTime = null;
        if ($conn->isTableExists($sitemapTable)) {
            $sitemapCount = (int)$conn->fetchOne($conn->select()->from($sitemapTable, ['COUNT(*)']));
            $latestSitemapTime = $conn->fetchOne(
                $conn->select()->from($sitemapTable, ['MAX(sitemap_time)'])
            ) ?: null;
        }

        $enabledCount = (int)$this->productCollectionFactory->create()
            ->addAttributeToFilter('status', 1)
            ->getSize();

        $missingMetaDescCount = (int)$this->productCollectionFactory->create()
            ->addAttributeToFilter('status', 1)
            ->addAttributeToFilter([
                ['attribute' => 'meta_description', 'null' => true],
                ['attribute' => 'meta_description', 'eq' => ''],
            ])
            ->getSize();

        $recommendations = [];
        if (!$canonicalProducts) {
            $recommendations[] = 'Enable canonical meta tags for products (catalog/seo/product_canonical_tag).';
        }
        if (!$canonicalCategories) {
            $recommendations[] = 'Enable canonical meta tags for categories (catalog/seo/category_canonical_tag).';
        }
        if ($sitemapCount === 0) {
            $recommendations[] = 'Configure and generate at least one XML sitemap in Marketing -> SEO & Search -> Site Map.';
        }
        if ($missingMetaDescCount > 0) {
            $recommendations[] = sprintf(
                '%d enabled product(s) are missing meta_description (target <= 160 characters).',
                $missingMetaDescCount
            );
        }
        if (stripos($searchRobots, 'NOINDEX') !== false) {
            $recommendations[] = "Default robots directive is currently '$searchRobots' (verify intentional for non-production environments).";
        }

        $health = empty($recommendations) ? 'EXCELLENT' : (count($recommendations) <= 2 ? 'GOOD' : 'NEEDS_ATTENTION');

        return [
            'overall_seo_health' => $health,
            'canonical_products_enabled' => $canonicalProducts,
            'canonical_categories_enabled' => $canonicalCategories,
            'default_robots' => $searchRobots ?: 'INDEX,FOLLOW',
            'sitemap_count' => $sitemapCount,
            'latest_sitemap_time' => $latestSitemapTime,
            'sitemap_status' => $sitemapCount > 0 ? 'CONFIGURED' : 'NOT_CONFIGURED',
            'enabled_products_count' => $enabledCount,
            'products_missing_meta_description' => $missingMetaDescCount,
            'recommendations' => $recommendations,
        ];
    }
}
