<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Sales\Api\OrderRepositoryInterface;

class OrderHandler
{
    private OrderRepositoryInterface $orderRepository;
    private SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory;

    public function __construct(
        OrderRepositoryInterface $orderRepository,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
    ) {
        $this->orderRepository = $orderRepository;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
    }

    public function listOrders(array $params, bool $maskPii = false): array
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min((int)($params['limit'] ?? 20), 100));

        $builder = $this->searchCriteriaBuilderFactory->create();
        $builder->setCurrentPage($page);
        $builder->setPageSize($limit);

        if (!empty($params['status'])) {
            $builder->addFilter('status', (string)$params['status']);
        }
        if (!empty($params['customer_email'])) {
            $builder->addFilter('customer_email', (string)$params['customer_email']);
        }

        $results = $this->orderRepository->getList($builder->create());

        $orders = [];
        foreach ($results->getItems() as $order) {
            $email = (string)$order->getCustomerEmail();
            $firstname = (string)$order->getCustomerFirstname();
            $lastname = (string)$order->getCustomerLastname();

            $orders[] = [
                'entity_id' => (int)$order->getEntityId(),
                'increment_id' => $order->getIncrementId(),
                'status' => $order->getStatus(),
                'state' => $order->getState(),
                'grand_total' => (float)$order->getGrandTotal(),
                'currency' => $order->getOrderCurrencyCode(),
                'total_qty_ordered' => (float)$order->getTotalQtyOrdered(),
                'customer_email' => $maskPii ? $this->maskEmail($email) : $email,
                'customer_firstname' => $maskPii ? $this->maskName($firstname) : $firstname,
                'customer_lastname' => $maskPii ? $this->maskName($lastname) : $lastname,
                'created_at' => $order->getCreatedAt(),
            ];
        }

        return [
            'total_count' => $results->getTotalCount(),
            'page' => $page,
            'limit' => $limit,
            'orders' => $orders,
        ];
    }

    public function getOrder(array $params, bool $maskPii = false): array
    {
        $orderId = $params['order_id'] ?? $params['increment_id'] ?? null;
        if ($orderId === null || $orderId === '') {
            throw new \InvalidArgumentException('order_id or increment_id is required.');
        }

        if (isset($params['order_id']) && is_numeric($params['order_id'])) {
            $order = $this->orderRepository->get((int)$params['order_id']);
        } else {
            $incrementId = trim((string)($params['increment_id'] ?? $orderId));
            $builder = $this->searchCriteriaBuilderFactory->create();
            $builder->addFilter('increment_id', $incrementId);
            $list = $this->orderRepository->getList($builder->create());
            $items = $list->getItems();
            if (empty($items)) {
                if (is_numeric($orderId)) {
                    $order = $this->orderRepository->get((int)$orderId);
                } else {
                    throw new \InvalidArgumentException("Order not found with increment ID: $incrementId");
                }
            } else {
                $order = reset($items);
            }
        }

        $items = [];
        foreach ($order->getAllVisibleItems() as $item) {
            $items[] = [
                'item_id' => (int)$item->getItemId(),
                'sku' => $item->getSku(),
                'name' => $item->getName(),
                'qty_ordered' => (float)$item->getQtyOrdered(),
                'price' => (float)$item->getPrice(),
                'row_total' => (float)$item->getRowTotal(),
            ];
        }

        $history = [];
        foreach ($order->getStatusHistories() as $comment) {
            $history[] = [
                'comment_id' => (int)$comment->getEntityId(),
                'status' => $comment->getStatus(),
                'comment' => $comment->getComment(),
                'is_customer_notified' => (int)$comment->getIsCustomerNotified(),
                'created_at' => $comment->getCreatedAt(),
            ];
        }

        $email = (string)$order->getCustomerEmail();

        return [
            'entity_id' => (int)$order->getEntityId(),
            'increment_id' => $order->getIncrementId(),
            'status' => $order->getStatus(),
            'state' => $order->getState(),
            'grand_total' => (float)$order->getGrandTotal(),
            'subtotal' => (float)$order->getSubtotal(),
            'shipping_amount' => (float)$order->getShippingAmount(),
            'tax_amount' => (float)$order->getTaxAmount(),
            'currency' => $order->getOrderCurrencyCode(),
            'customer_email' => $maskPii ? $this->maskEmail($email) : $email,
            'items' => $items,
            'status_history' => $history,
            'created_at' => $order->getCreatedAt(),
        ];
    }

    public function addComment(array $params, bool $dryRun = false): array
    {
        $orderId = (int)($params['order_id'] ?? 0);
        $commentText = trim((string)($params['comment'] ?? ''));
        $status = isset($params['status']) && $params['status'] !== '' ? (string)$params['status'] : null;
        $notify = (bool)($params['notify'] ?? false);
        $visibleOnFront = (bool)($params['visible_on_front'] ?? false);

        if ($orderId <= 0 || $commentText === '') {
            throw new \InvalidArgumentException('order_id and comment are required.');
        }

        $order = $this->orderRepository->get($orderId);

        if ($status !== null) {
            $allowedStatuses = $order->getConfig()->getStateStatuses($order->getState());
            if (!array_key_exists($status, $allowedStatuses)) {
                throw new \InvalidArgumentException(
                    sprintf("Status '%s' is not valid for order state '%s'.", $status, (string)$order->getState())
                );
            }
        }

        if ($dryRun) {
            return [
                'dry_run' => true,
                'order_id' => $orderId,
                'increment_id' => $order->getIncrementId(),
                'current_status' => $order->getStatus(),
                'new_status' => $status ?? $order->getStatus(),
                'comment' => $commentText,
                'notify' => $notify,
                'visible_on_front' => $visibleOnFront,
                'message' => 'Order comment previewed successfully.',
            ];
        }

        $history = $order->addCommentToStatusHistory($commentText, $status ?? false, $visibleOnFront);
        $history->setIsCustomerNotified($notify ? 1 : 0);
        $this->orderRepository->save($order);

        return [
            'success' => true,
            'order_id' => $orderId,
            'comment' => $commentText,
            'status' => $order->getStatus(),
            'customer_notified' => $notify,
        ];
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return $this->maskName($email);
        }
        [$local, $domain] = explode('@', $email, 2);
        return $this->maskName($local) . '@' . $domain;
    }

    private function maskName(string $value): string
    {
        $len = mb_strlen($value);
        if ($len <= 1) {
            return $len === 1 ? '*' : '';
        }
        return mb_substr($value, 0, 1) . str_repeat('*', min(5, $len - 1));
    }
}
