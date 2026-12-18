<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\FilterGroupBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Registry;

class ProductHandler
{
    private const ALLOWED_PRODUCT_TYPES = ['simple', 'virtual', 'downloadable'];

    private ProductRepositoryInterface $productRepository;
    private SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory;
    private FilterBuilder $filterBuilder;
    private FilterGroupBuilder $filterGroupBuilder;
    private ProductFactory $productFactory;
    private Registry $registry;

    public function __construct(
        ProductRepositoryInterface $productRepository,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        FilterBuilder $filterBuilder,
        FilterGroupBuilder $filterGroupBuilder,
        ProductFactory $productFactory,
        Registry $registry
    ) {
        $this->productRepository = $productRepository;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
        $this->filterBuilder = $filterBuilder;
        $this->filterGroupBuilder = $filterGroupBuilder;
        $this->productFactory = $productFactory;
        $this->registry = $registry;
    }

    public function listProducts(array $params): array
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min((int)($params['limit'] ?? 20), 100));

        $builder = $this->searchCriteriaBuilderFactory->create();
        $builder->setCurrentPage($page);
        $builder->setPageSize($limit);

        if (!empty($params['type_id'])) {
            $builder->addFilter('type_id', (string)$params['type_id']);
        }
        if (isset($params['status'])) {
            $builder->addFilter('status', (int)$params['status']);
        }

        $searchResults = $this->productRepository->getList($builder->create());

        $items = [];
        foreach ($searchResults->getItems() as $product) {
            $items[] = [
                'id' => (int)$product->getId(),
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'price' => (float)$product->getPrice(),
                'type_id' => $product->getTypeId(),
                'status' => (int)$product->getStatus(),
                'visibility' => (int)$product->getVisibility(),
                'created_at' => $product->getCreatedAt(),
            ];
        }

        return [
            'total_count' => $searchResults->getTotalCount(),
            'page' => $page,
            'limit' => $limit,
            'items' => $items,
        ];
    }

    public function getProduct(array $params): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        $product = $this->productRepository->get($sku);

        return [
            'id' => (int)$product->getId(),
            'sku' => $product->getSku(),
            'name' => $product->getName(),
            'type_id' => $product->getTypeId(),
            'price' => (float)$product->getPrice(),
            'special_price' => $product->getSpecialPrice() !== null ? (float)$product->getSpecialPrice() : null,
            'status' => (int)$product->getStatus(),
            'visibility' => (int)$product->getVisibility(),
            'weight' => (float)$product->getWeight(),
            'category_ids' => $product->getCategoryIds(),
            'meta_title' => $product->getMetaTitle(),
            'meta_keyword' => $product->getMetaKeyword(),
            'meta_description' => $product->getMetaDescription(),
            'created_at' => $product->getCreatedAt(),
            'updated_at' => $product->getUpdatedAt(),
        ];
    }

    public function searchProducts(array $params): array
    {
        $query = trim((string)($params['query'] ?? ''));
        if ($query === '') {
            throw new \InvalidArgumentException('Search query is required.');
        }
        $limit = max(1, min((int)($params['limit'] ?? 20), 100));

        $nameFilter = $this->filterBuilder
            ->setField('name')
            ->setConditionType('like')
            ->setValue('%' . $query . '%')
            ->create();
        $skuFilter = $this->filterBuilder
            ->setField('sku')
            ->setConditionType('like')
            ->setValue('%' . $query . '%')
            ->create();

        $orGroup = $this->filterGroupBuilder
            ->addFilter($nameFilter)
            ->addFilter($skuFilter)
            ->create();

        $builder = $this->searchCriteriaBuilderFactory->create();
        $builder->setFilterGroups([$orGroup]);
        $builder->setPageSize($limit);

        $results = $this->productRepository->getList($builder->create());

        $items = [];
        foreach ($results->getItems() as $product) {
            $items[] = [
                'id' => (int)$product->getId(),
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'price' => (float)$product->getPrice(),
                'type_id' => $product->getTypeId(),
            ];
        }

        return [
            'query' => $query,
            'total_count' => $results->getTotalCount(),
            'items' => $items,
        ];
    }

    public function createProduct(array $params, bool $dryRun = false): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        $name = trim((string)($params['name'] ?? ''));
        if ($sku === '' || $name === '') {
            throw new \InvalidArgumentException('sku and name are required.');
        }
        if (!array_key_exists('price', $params) || !is_numeric($params['price'])) {
            throw new \InvalidArgumentException('Numeric price is required.');
        }

        $price = (float)$params['price'];
        $qty = array_key_exists('qty', $params) ? (float)$params['qty'] : 100.0;
        $typeId = trim((string)($params['type_id'] ?? 'simple'));
        $attributeSetId = (int)($params['attribute_set_id'] ?? 4);

        if ($price < 0 || $qty < 0) {
            throw new \InvalidArgumentException('price and qty must be non-negative.');
        }
        if (!in_array($typeId, self::ALLOWED_PRODUCT_TYPES, true)) {
            throw new \InvalidArgumentException(
                'Unsupported type_id. Allowed: ' . implode(', ', self::ALLOWED_PRODUCT_TYPES)
            );
        }

        if ($dryRun) {
            return [
                'dry_run' => true,
                'sku' => $sku,
                'name' => $name,
                'price' => $price,
                'type_id' => $typeId,
                'qty' => $qty,
                'message' => 'Product creation previewed successfully.',
            ];
        }

        $product = $this->productFactory->create();
        $product->setSku($sku);
        $product->setName($name);
        $product->setPrice($price);
        $product->setTypeId($typeId);
        $product->setAttributeSetId($attributeSetId);
        $product->setStatus((int)($params['status'] ?? 1));
        $product->setVisibility((int)($params['visibility'] ?? 4));
        $product->setWeight((float)($params['weight'] ?? 1.0));

        if (!empty($params['description'])) {
            $product->setCustomAttribute('description', (string)$params['description']);
        }
        if (!empty($params['short_description'])) {
            $product->setCustomAttribute('short_description', (string)$params['short_description']);
        }

        $product->setStockData([
            'use_config_manage_stock' => 1,
            'is_in_stock' => $qty > 0 ? 1 : 0,
            'qty' => $qty,
        ]);

        $saved = $this->productRepository->save($product);

        return [
            'success' => true,
            'id' => (int)$saved->getId(),
            'sku' => $saved->getSku(),
            'name' => $saved->getName(),
            'price' => (float)$saved->getPrice(),
            'status' => (int)$saved->getStatus(),
            'visibility' => (int)$saved->getVisibility(),
        ];
    }

    public function updateProduct(array $params, bool $dryRun = false): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        if (isset($params['price']) && (!is_numeric($params['price']) || (float)$params['price'] < 0)) {
            throw new \InvalidArgumentException('price must be a non-negative number.');
        }

        $product = $this->productRepository->get($sku);

        if ($dryRun) {
            return [
                'dry_run' => true,
                'sku' => $sku,
                'current' => [
                    'name' => $product->getName(),
                    'price' => (float)$product->getPrice(),
                    'status' => (int)$product->getStatus(),
                    'visibility' => (int)$product->getVisibility(),
                ],
                'preview_updates' => $params,
                'message' => 'Product update simulated successfully.',
            ];
        }

        if (isset($params['name'])) {
            $product->setName((string)$params['name']);
        }
        if (isset($params['price'])) {
            $product->setPrice((float)$params['price']);
        }
        if (array_key_exists('special_price', $params)) {
            $product->setSpecialPrice($params['special_price'] !== null ? (float)$params['special_price'] : null);
        }
        if (isset($params['status'])) {
            $product->setStatus((int)$params['status']);
        }
        if (isset($params['visibility'])) {
            $product->setVisibility((int)$params['visibility']);
        }
        if (isset($params['weight'])) {
            $product->setWeight((float)$params['weight']);
        }
        if (isset($params['description'])) {
            $product->setCustomAttribute('description', (string)$params['description']);
        }
        if (isset($params['short_description'])) {
            $product->setCustomAttribute('short_description', (string)$params['short_description']);
        }
        if (isset($params['meta_title'])) {
            $product->setCustomAttribute('meta_title', (string)$params['meta_title']);
        }
        if (isset($params['meta_description'])) {
            $product->setCustomAttribute('meta_description', (string)$params['meta_description']);
        }

        $saved = $this->productRepository->save($product);

        return [
            'success' => true,
            'sku' => $saved->getSku(),
            'name' => $saved->getName(),
            'price' => (float)$saved->getPrice(),
            'status' => (int)$saved->getStatus(),
        ];
    }

    public function updatePrice(array $params, bool $dryRun = false): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        $hasPrice = array_key_exists('price', $params) && $params['price'] !== null && $params['price'] !== '';
        $hasSpecial = array_key_exists('special_price', $params);
        if (!$hasPrice && !$hasSpecial) {
            throw new \InvalidArgumentException('At least one of price or special_price is required.');
        }

        if ($hasPrice && (!is_numeric($params['price']) || (float)$params['price'] < 0)) {
            throw new \InvalidArgumentException('price must be a non-negative number.');
        }
        if ($hasSpecial && $params['special_price'] !== null && (!is_numeric($params['special_price']) || (float)$params['special_price'] < 0)) {
            throw new \InvalidArgumentException('special_price must be a non-negative number or null.');
        }

        $product = $this->productRepository->get($sku);
        $oldPrice = (float)$product->getPrice();
        $newPrice = $hasPrice ? (float)$params['price'] : $oldPrice;
        $specialPrice = $hasSpecial
            ? ($params['special_price'] !== null ? (float)$params['special_price'] : null)
            : ($product->getSpecialPrice() !== null ? (float)$product->getSpecialPrice() : null);

        if ($dryRun) {
            return [
                'dry_run' => true,
                'sku' => $sku,
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'special_price' => $specialPrice,
                'message' => 'Price update previewed successfully.',
            ];
        }

        if ($hasPrice) {
            $product->setPrice($newPrice);
        }
        if ($hasSpecial) {
            $product->setSpecialPrice($specialPrice);
        }
        $this->productRepository->save($product);

        return [
            'success' => true,
            'sku' => $sku,
            'old_price' => $oldPrice,
            'new_price' => $newPrice,
            'special_price' => $specialPrice,
        ];
    }

    public function deleteProduct(array $params, bool $confirm = false, bool $dryRun = false): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        $product = $this->productRepository->get($sku);
        $id = (int)$product->getId();

        if ($dryRun) {
            return [
                'dry_run' => true,
                'sku' => $sku,
                'product_id' => $id,
                'name' => $product->getName(),
                'message' => 'Product deletion simulated (no changes persisted).',
            ];
        }

        if (!$confirm) {
            throw new \InvalidArgumentException('Explicit confirmation (confirm=true) is required to delete a product.');
        }

        $registeredHere = false;
        if (!$this->registry->registry('isSecureArea')) {
            $this->registry->register('isSecureArea', true);
            $registeredHere = true;
        }

        try {
            $this->productRepository->delete($product);
        } finally {
            if ($registeredHere) {
                $this->registry->unregister('isSecureArea');
            }
        }

        return [
            'success' => true,
            'deleted_sku' => $sku,
            'deleted_id' => $id,
            'message' => 'Product permanently deleted.',
        ];
    }
}
