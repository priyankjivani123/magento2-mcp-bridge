<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Action;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;

class CustomerHandler
{
    private CustomerRepositoryInterface $customerRepository;
    private CustomerInterfaceFactory $customerFactory;
    private SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory;

    public function __construct(
        CustomerRepositoryInterface $customerRepository,
        CustomerInterfaceFactory $customerFactory,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
    ) {
        $this->customerRepository = $customerRepository;
        $this->customerFactory = $customerFactory;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
    }

    public function listCustomers(array $params, bool $maskPii = false): array
    {
        $page = max(1, (int)($params['page'] ?? 1));
        $limit = max(1, min((int)($params['limit'] ?? 20), 100));

        $builder = $this->searchCriteriaBuilderFactory->create();
        $builder->setCurrentPage($page);
        $builder->setPageSize($limit);

        $results = $this->customerRepository->getList($builder->create());

        $customers = [];
        foreach ($results->getItems() as $cust) {
            $email = (string)$cust->getEmail();
            $firstname = (string)$cust->getFirstname();
            $lastname = (string)$cust->getLastname();

            $customers[] = [
                'id' => (int)$cust->getId(),
                'email' => $maskPii ? $this->maskEmail($email) : $email,
                'firstname' => $maskPii ? $this->maskName($firstname) : $firstname,
                'lastname' => $maskPii ? $this->maskName($lastname) : $lastname,
                'group_id' => (int)$cust->getGroupId(),
                'website_id' => (int)$cust->getWebsiteId(),
                'created_at' => $cust->getCreatedAt(),
            ];
        }

        return [
            'total_count' => $results->getTotalCount(),
            'page' => $page,
            'limit' => $limit,
            'customers' => $customers,
        ];
    }

    public function getCustomer(array $params, bool $maskPii = false): array
    {
        $customerId = (int)($params['customer_id'] ?? 0);
        if ($customerId <= 0) {
            throw new \InvalidArgumentException('customer_id is required.');
        }

        $cust = $this->customerRepository->getById($customerId);
        $email = (string)$cust->getEmail();
        $firstname = (string)$cust->getFirstname();
        $lastname = (string)$cust->getLastname();

        return [
            'id' => (int)$cust->getId(),
            'email' => $maskPii ? $this->maskEmail($email) : $email,
            'firstname' => $maskPii ? $this->maskName($firstname) : $firstname,
            'lastname' => $maskPii ? $this->maskName($lastname) : $lastname,
            'group_id' => (int)$cust->getGroupId(),
            'website_id' => (int)$cust->getWebsiteId(),
            'created_at' => $cust->getCreatedAt(),
            'updated_at' => $cust->getUpdatedAt(),
        ];
    }

    public function createCustomer(array $params, bool $dryRun = false): array
    {
        $email = trim((string)($params['email'] ?? ''));
        $firstname = trim((string)($params['firstname'] ?? ''));
        $lastname = trim((string)($params['lastname'] ?? ''));
        $websiteId = max(1, (int)($params['website_id'] ?? 1));

        if ($email === '' || $firstname === '' || $lastname === '') {
            throw new \InvalidArgumentException('email, firstname, and lastname are required.');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Invalid customer email address.');
        }

        if ($dryRun) {
            return [
                'dry_run' => true,
                'email' => $email,
                'firstname' => $firstname,
                'lastname' => $lastname,
                'website_id' => $websiteId,
                'message' => 'Customer creation previewed successfully.',
            ];
        }

        $customer = $this->customerFactory->create();
        $customer->setEmail($email);
        $customer->setFirstname($firstname);
        $customer->setLastname($lastname);
        $customer->setWebsiteId($websiteId);

        $saved = $this->customerRepository->save($customer);

        return [
            'success' => true,
            'id' => (int)$saved->getId(),
            'email' => $saved->getEmail(),
            'firstname' => $saved->getFirstname(),
            'lastname' => $saved->getLastname(),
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
