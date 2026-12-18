<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;

class InventoryHandler
{
    private ProductRepositoryInterface $productRepository;
    private StockRegistryInterface $stockRegistry;

    public function __construct(
        ProductRepositoryInterface $productRepository,
        StockRegistryInterface $stockRegistry
    ) {
        $this->productRepository = $productRepository;
        $this->stockRegistry = $stockRegistry;
    }

    public function getStock(array $params): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        $product = $this->productRepository->get($sku);
        $stockItem = $this->stockRegistry->getStockItemBySku($sku);

        return [
            'sku' => $sku,
            'product_id' => (int)$product->getId(),
            'qty' => (float)$stockItem->getQty(),
            'is_in_stock' => (bool)$stockItem->getIsInStock(),
            'manage_stock' => (bool)$stockItem->getManageStock(),
        ];
    }

    public function updateStock(array $params, bool $dryRun = false): array
    {
        $sku = trim((string)($params['sku'] ?? ''));
        if ($sku === '') {
            throw new \InvalidArgumentException('Product SKU is required.');
        }

        $hasQty = array_key_exists('qty', $params) && $params['qty'] !== null && $params['qty'] !== '';
        $hasInStock = array_key_exists('is_in_stock', $params);
        if (!$hasQty && !$hasInStock) {
            throw new \InvalidArgumentException('At least one of qty or is_in_stock is required.');
        }
        if ($hasQty && (!is_numeric($params['qty']) || (float)$params['qty'] < 0)) {
            throw new \InvalidArgumentException('qty must be a non-negative number.');
        }

        $stockItem = $this->stockRegistry->getStockItemBySku($sku);
        $currentQty = (float)$stockItem->getQty();
        $newQty = $hasQty ? (float)$params['qty'] : $currentQty;
        $newInStock = $hasInStock
            ? filter_var($params['is_in_stock'], FILTER_VALIDATE_BOOLEAN)
            : ($newQty > 0);

        if ($dryRun) {
            return [
                'dry_run' => true,
                'sku' => $sku,
                'current_qty' => $currentQty,
                'current_is_in_stock' => (bool)$stockItem->getIsInStock(),
                'new_qty' => $newQty,
                'is_in_stock' => $newInStock,
                'message' => 'Stock update previewed.',
            ];
        }

        if ($hasQty) {
            $stockItem->setQty($newQty);
        }
        $stockItem->setIsInStock($newInStock);
        $this->stockRegistry->updateStockItemBySku($sku, $stockItem);

        return [
            'success' => true,
            'sku' => $sku,
            'qty' => $newQty,
            'is_in_stock' => $newInStock,
        ];
    }
}
