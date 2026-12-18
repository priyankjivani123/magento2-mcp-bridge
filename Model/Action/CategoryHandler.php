<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;

class CategoryHandler
{
    private CategoryRepositoryInterface $categoryRepository;
    private CategoryFactory $categoryFactory;

    public function __construct(
        CategoryRepositoryInterface $categoryRepository,
        CategoryFactory $categoryFactory
    ) {
        $this->categoryRepository = $categoryRepository;
        $this->categoryFactory = $categoryFactory;
    }

    public function getCategory(array $params): array
    {
        $categoryId = (int)($params['category_id'] ?? 0);
        if ($categoryId <= 0) {
            throw new \InvalidArgumentException('category_id is required.');
        }

        $cat = $this->categoryRepository->get($categoryId);

        return [
            'id' => (int)$cat->getId(),
            'name' => $cat->getName(),
            'parent_id' => (int)$cat->getParentId(),
            'is_active' => (bool)$cat->getIsActive(),
            'position' => (int)$cat->getPosition(),
            'level' => (int)$cat->getLevel(),
            'product_count' => (int)$cat->getProductCount(),
        ];
    }

    public function getCategoryTree(array $params): array
    {
        $rootId = max(1, (int)($params['root_id'] ?? 2));
        $root = $this->categoryRepository->get($rootId);

        $childIds = array_filter(explode(',', (string)$root->getChildren()));
        $children = [];

        foreach ($childIds as $id) {
            try {
                $child = $this->categoryRepository->get((int)$id);
                $children[] = [
                    'id' => (int)$child->getId(),
                    'name' => $child->getName(),
                    'is_active' => (bool)$child->getIsActive(),
                    'level' => (int)$child->getLevel(),
                    'product_count' => (int)$child->getProductCount(),
                ];
            } catch (\Throwable $e) {
                // Skip missing child category
            }
        }

        return [
            'root_id' => $rootId,
            'root_name' => $root->getName(),
            'subcategories_count' => count($children),
            'children' => $children,
        ];
    }

    public function createCategory(array $params, bool $dryRun = false): array
    {
        $name = trim((string)($params['name'] ?? ''));
        $parentId = max(1, (int)($params['parent_id'] ?? 2));
        $isActive = array_key_exists('is_active', $params)
            ? filter_var($params['is_active'], FILTER_VALIDATE_BOOLEAN)
            : true;

        if ($name === '') {
            throw new \InvalidArgumentException('Category name is required.');
        }

        // Validate parent exists before creating or previewing
        $this->categoryRepository->get($parentId);

        if ($dryRun) {
            return [
                'dry_run' => true,
                'name' => $name,
                'parent_id' => $parentId,
                'is_active' => $isActive,
                'message' => 'Category creation previewed successfully.',
            ];
        }

        $category = $this->categoryFactory->create();
        $category->setName($name);
        $category->setParentId($parentId);
        $category->setIsActive($isActive);
        $category->setIncludeInMenu(true);

        $saved = $this->categoryRepository->save($category);

        return [
            'success' => true,
            'id' => (int)$saved->getId(),
            'name' => $saved->getName(),
            'parent_id' => (int)$saved->getParentId(),
            'is_active' => (bool)$saved->getIsActive(),
        ];
    }
}
