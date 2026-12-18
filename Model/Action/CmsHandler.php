<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;

class CmsHandler
{
    private PageRepositoryInterface $pageRepository;
    private BlockRepositoryInterface $blockRepository;
    private SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory;

    public function __construct(
        PageRepositoryInterface $pageRepository,
        BlockRepositoryInterface $blockRepository,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
    ) {
        $this->pageRepository = $pageRepository;
        $this->blockRepository = $blockRepository;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
    }

    public function listCmsPages(array $params): array
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min((int)($params['limit'] ?? 50), 100));

        $builder = $this->searchCriteriaBuilderFactory->create();
        $builder->setCurrentPage($page);
        $builder->setPageSize($limit);
        $list = $this->pageRepository->getList($builder->create());

        $items = [];
        foreach ($list->getItems() as $cmsPage) {
            $items[] = [
                'id' => (int)$cmsPage->getId(),
                'identifier' => $cmsPage->getIdentifier(),
                'title' => $cmsPage->getTitle(),
                'is_active' => (bool)$cmsPage->isActive(),
            ];
        }

        return [
            'total_count' => $list->getTotalCount(),
            'page' => $page,
            'limit' => $limit,
            'pages' => $items,
        ];
    }

    public function getCmsPage(array $params): array
    {
        $pageId = (int)($params['page_id'] ?? 0);
        if ($pageId <= 0) {
            throw new \InvalidArgumentException('page_id is required.');
        }

        $page = $this->pageRepository->getById($pageId);

        return [
            'id' => (int)$page->getId(),
            'identifier' => $page->getIdentifier(),
            'title' => $page->getTitle(),
            'is_active' => (bool)$page->isActive(),
            'content_heading' => $page->getContentHeading(),
        ];
    }

    public function listCmsBlocks(array $params): array
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min((int)($params['limit'] ?? 50), 100));

        $builder = $this->searchCriteriaBuilderFactory->create();
        $builder->setCurrentPage($page);
        $builder->setPageSize($limit);
        $list = $this->blockRepository->getList($builder->create());

        $items = [];
        foreach ($list->getItems() as $block) {
            $items[] = [
                'id' => (int)$block->getId(),
                'identifier' => $block->getIdentifier(),
                'title' => $block->getTitle(),
                'is_active' => (bool)$block->isActive(),
            ];
        }

        return [
            'total_count' => $list->getTotalCount(),
            'page' => $page,
            'limit' => $limit,
            'blocks' => $items,
        ];
    }

    public function getCmsBlock(array $params): array
    {
        $blockId = (int)($params['block_id'] ?? 0);
        if ($blockId <= 0) {
            throw new \InvalidArgumentException('block_id is required.');
        }

        $block = $this->blockRepository->getById($blockId);

        return [
            'id' => (int)$block->getId(),
            'identifier' => $block->getIdentifier(),
            'title' => $block->getTitle(),
            'is_active' => (bool)$block->isActive(),
        ];
    }
}
