<?php
declare(strict_types=1);

namespace Magento\Framework\Component {
    if (!class_exists(ComponentRegistrar::class, false)) {
        class ComponentRegistrar
        {
            public const MODULE = 'module';
            public static function register(string $type, string $componentName, string $path): void {}
        }
    }
}

namespace Magento\Framework\Data {
    if (!interface_exists(OptionSourceInterface::class, false)) {
        interface OptionSourceInterface
        {
            public function toOptionArray(): array;
        }
    }
}

namespace Magento\Framework {
    if (!class_exists(DataObject::class, false)) {
        class DataObject
        {
            protected array $_data = [];
            public function __construct(array $data = []) { $this->_data = $data; }
            public function getData(?string $key = null) { return $key === null ? $this->_data : ($this->_data[$key] ?? null); }
            public function setData(string $key, $value = null) { $this->_data[$key] = $value; return $this; }
        }
    }
    if (!interface_exists(AuthorizationInterface::class, false)) {
        interface AuthorizationInterface
        {
            public function isAllowed($resource, $privilege = null);
        }
    }
    if (!class_exists(Phrase::class, false)) {
        class Phrase
        {
            private string $text;
            private array $args;
            public function __construct($text, array $args = []) {
                $this->text = (string)$text;
                $this->args = $args;
            }
            public function render(): string {
                $msg = $this->text;
                foreach ($this->args as $idx => $arg) {
                    $msg = str_replace('%' . ($idx + 1), (string)$arg, $msg);
                }
                return $msg;
            }
            public function getText(): string { return $this->text; }
            public function __toString(): string { return $this->render(); }
        }
    }
}

namespace Magento\Framework\Exception {
    if (!class_exists(LocalizedException::class, false)) {
        class LocalizedException extends \Exception
        {
            public function __construct($phrase, ?\Exception $cause = null, int $code = 0)
            {
                $msg = is_object($phrase) && method_exists($phrase, 'render') ? $phrase->render() : (string)$phrase;
                parent::__construct($msg, $code, $cause);
            }
        }
    }
    if (!class_exists(AuthorizationException::class, false)) {
        class AuthorizationException extends LocalizedException {}
    }
    if (!class_exists(NoSuchEntityException::class, false)) {
        class NoSuchEntityException extends LocalizedException {}
    }
}

namespace Magento\Framework\App\Config {
    if (!interface_exists(ScopeConfigInterface::class, false)) {
        interface ScopeConfigInterface
        {
            public const SCOPE_TYPE_DEFAULT = 'default';
            public function getValue($path, $scopeType = 'default', $scopeCode = null);
            public function isSetFlag($path, $scopeType = 'default', $scopeCode = null): bool;
        }
    }
}

namespace Magento\Framework\App {
    if (!interface_exists(CacheInterface::class, false)) {
        interface CacheInterface
        {
            public function load($identifier);
            public function save($data, $identifier, $tags = [], $lifeTime = null);
        }
    }
    if (!class_exists(DeploymentConfig::class, false)) {
        class DeploymentConfig
        {
            public function get($key = null, $defaultValue = null) { return $defaultValue; }
        }
    }
    if (!interface_exists(ProductMetadataInterface::class, false)) {
        interface ProductMetadataInterface
        {
            public function getEdition(): string;
            public function getVersion(): string;
        }
    }
    if (!interface_exists(ResourceConnection::class, false)) {
        class ResourceConnection
        {
            public function getConnection($resourceName = 'default') { return null; }
            public function getTableName($modelEntity) { return (string)$modelEntity; }
        }
    }
}

namespace Magento\Framework\App\Filesystem {
    if (!class_exists(DirectoryList::class, false)) {
        class DirectoryList
        {
            public const LOG = 'log';
            public function getPath($code) { return sys_get_temp_dir(); }
        }
    }
}

namespace Magento\Framework\App\Cache {
    if (!interface_exists(TypeListInterface::class, false)) {
        interface TypeListInterface
        {
            public function getTypes();
            public function cleanType($typeCode);
        }
    }
}

namespace Magento\Framework\App\Cache\Frontend {
    if (!class_exists(Pool::class, false)) {
        class Pool implements \IteratorAggregate
        {
            public function getIterator(): \Traversable { return new \ArrayIterator([]); }
        }
    }
}

namespace Magento\Indexer\Model\Indexer {
    if (!class_exists(CollectionFactory::class, false)) {
        class CollectionFactory
        {
            public function create(array $data = []) { return []; }
        }
    }
}

namespace Magento\Framework\Module {
    if (!interface_exists(ModuleListInterface::class, false)) {
        interface ModuleListInterface
        {
            public function getNames(): array;
        }
    }
}

namespace Magento\Framework\Encryption {
    if (!interface_exists(EncryptorInterface::class, false)) {
        interface EncryptorInterface
        {
            public function encrypt($data);
            public function decrypt($data);
        }
    }
}

namespace Magento\Framework\HTTP\PhpEnvironment {
    if (!class_exists(RemoteAddress::class, false)) {
        class RemoteAddress
        {
            public function getRemoteAddress($ipToLong = false) { return '127.0.0.1'; }
        }
    }
    if (!class_exists(Request::class, false)) {
        class Request
        {
            public function getHeader($header, $default = false) { return $default; }
        }
    }
}

namespace Magento\Store\Model {
    if (!interface_exists(ScopeInterface::class, false)) {
        interface ScopeInterface
        {
            public const SCOPE_STORE = 'store';
            public const SCOPE_WEBSITE = 'website';
        }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class, false)) {
        interface LoggerInterface
        {
            public function emergency($message, array $context = []): void;
            public function alert($message, array $context = []): void;
            public function critical($message, array $context = []): void;
            public function error($message, array $context = []): void;
            public function warning($message, array $context = []): void;
            public function notice($message, array $context = []): void;
            public function info($message, array $context = []): void;
            public function debug($message, array $context = []): void;
            public function log($level, $message, array $context = []): void;
        }
    }
}

namespace {
    if (!function_exists('__')) {
        function __($text, ...$args) {
            return new \Magento\Framework\Phrase($text, $args);
        }
    }

    spl_autoload_register(function ($class) {
        $prefix = "PriyankJivani\\McpBridge\\";
        if (strpos($class, $prefix) === 0) {
            $relative = substr($class, strlen($prefix));
            $file = __DIR__ . '/../' . str_replace('\\', '/', $relative) . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
    });
}
