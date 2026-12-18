<?php
declare(strict_types=1);

namespace PriyankJivani\McpBridge\Model\Data;

use Magento\Framework\DataObject;
use PriyankJivani\McpBridge\Api\Data\McpRequestInterface;

class McpRequest extends DataObject implements McpRequestInterface
{
    private const MAX_PARAMS_BYTES = 65536;
    private const MAX_JSON_DEPTH = 16;

    public function getAction(): string
    {
        return trim((string)$this->getData(self::ACTION));
    }

    public function setAction(string $action): McpRequestInterface
    {
        return $this->setData(self::ACTION, $action);
    }

    public function getParams(): string
    {
        $params = $this->getData(self::PARAMS);
        return is_string($params) ? $params : (string)json_encode($params ?: []);
    }

    public function setParams(string $params): McpRequestInterface
    {
        return $this->setData(self::PARAMS, $params);
    }

    public function getParsedParams(): array
    {
        $params = $this->getData(self::PARAMS);
        if ($params === null || $params === '') {
            return [];
        }
        if (is_array($params)) {
            return $params;
        }
        if (is_string($params)) {
            if (strlen($params) > self::MAX_PARAMS_BYTES) {
                throw new \InvalidArgumentException('Request params payload exceeds maximum allowed size (64 KB).');
            }
            $trimmed = trim($params);
            if ($trimmed === '') {
                return [];
            }
            try {
                $decoded = json_decode($trimmed, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new \InvalidArgumentException('Invalid JSON in request params: ' . $e->getMessage());
            }
            if (!is_array($decoded)) {
                throw new \InvalidArgumentException('Request params JSON must decode to an object or array.');
            }
            return $decoded;
        }

        throw new \InvalidArgumentException('Unsupported params format.');
    }

    public function isDryRun(): bool
    {
        return (bool)$this->getData(self::DRY_RUN);
    }

    public function setDryRun(bool $dryRun): McpRequestInterface
    {
        return $this->setData(self::DRY_RUN, $dryRun);
    }

    public function isConfirm(): bool
    {
        return (bool)$this->getData(self::CONFIRM);
    }

    public function setConfirm(bool $confirm): McpRequestInterface
    {
        return $this->setData(self::CONFIRM, $confirm);
    }
}
