<?php

/**
 * PHPUnit bootstrap for CWM Scripture Library tests.
 *
 * Provides minimal Joomla stubs so library classes can be tested
 * without a full Joomla installation.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// Stub _JEXEC constant
if (!\defined('_JEXEC')) {
    \define('_JEXEC', 1);
}

// Stub Joomla\CMS\Language\Text if not available.
//
// $strings lets a test stand in a real language pack. Without it every key
// translates to itself, so the book names the library sees are English-shaped
// and the localised path -- the one #1688 is about -- cannot be exercised at
// all. Empty by default, so existing tests see the previous behaviour.
//
// eval() here and below is a fixed literal declaring a stub class in a
// namespace, the existing way this file substitutes for an absent CMS. No
// input reaches it.
if (!class_exists(\Joomla\CMS\Language\Text::class)) {
    // Create a minimal namespace structure
    eval('
        namespace Joomla\CMS\Language;
        class Text {
            public static array $strings = [];
            public static function _(string $key): string {
                return self::$strings[$key] ?? $key;
            }
            public static function sprintf(string $key, ...$args): string {
                return vsprintf(self::$strings[$key] ?? $key, $args);
            }
        }
    ');
}

// Stub Joomla\CMS\Log\Log if not available
if (!class_exists(\Joomla\CMS\Log\Log::class)) {
    eval('
        namespace Joomla\CMS\Log;
        class Log {
            public const ALL = 0;
            public const EMERGENCY = 1;
            public const ALERT = 2;
            public const CRITICAL = 4;
            public const ERROR = 8;
            public const WARNING = 16;
            public const NOTICE = 32;
            public const INFO = 64;
            public const DEBUG = 128;
            /** Every message added, so a test can read what the library logged. */
            public static array $entries = [];
            public static function add(string $message, int $priority = self::INFO, string $category = ""): void {
                self::$entries[] = $message;
            }
            public static function addLogger(array $options, int $priorities = self::ALL, array $categories = []): void {}
        }
    ');
}

// Stub the database contract the Bible providers query through.
//
// The library has no Joomla runtime dependency, so these do not exist here.
// They are only needed by tests that execute a provider's real query builder
// (see CrossChapterBindTest) -- ⚠️ note bind() declares $value BY REFERENCE,
// exactly as Joomla does, because that is the behaviour under test.
if (!interface_exists(\Joomla\Database\DatabaseInterface::class)) {
    eval('
        namespace Joomla\Database;
        interface DatabaseInterface {
            public function getQuery($new = false);
            public function createQuery();
            public function quoteName($name, $as = null);
            public function setQuery($query, $offset = 0, $limit = 0);
            public function loadObjectList($key = "", $class = "stdClass");
        }
    ');
}

if (!class_exists(\Joomla\Database\ParameterType::class)) {
    eval('
        namespace Joomla\Database;
        class ParameterType {
            public const BOOLEAN = "boolean";
            public const INTEGER = "integer";
            public const LARGE_OBJECT = "large_object";
            public const NULL = "null";
            public const STRING = "string";
        }
    ');
}

// Stub the HTTP client the providers build with HttpFactory::getHttp().
//
// A test sets HttpFactory::$responder to a callable(string $url, array $headers)
// that returns a response object or throws, and reads HttpFactory::$options for
// what each getHttp() call was given. Nothing here touches the network.
if (!class_exists(\Joomla\Http\HttpFactory::class)) {
    eval('
        namespace Joomla\Http;
        class Http {
            public function __construct(private $responder) {}
            public function get($url, array $headers = [], $timeout = null) {
                if (HttpFactory::$responder === null) {
                    throw new \RuntimeException("No HTTP responder set for " . $url);
                }
                return (HttpFactory::$responder)($url, $headers);
            }
        }
        class HttpFactory {
            public static array $options = [];
            public static $responder = null;
            public function getHttp($options = [], $adapters = null) {
                self::$options[] = $options;
                return new Http(self::$responder);
            }
        }
    ');
}

// Stub Joomla\CMS\Factory if not available.
//
// getLanguage()->getTag() reports Factory::$languageTag. A test that needs a
// site language sets it, and puts en-GB back when it finishes.
if (!class_exists(\Joomla\CMS\Factory::class)) {
    eval('
        namespace Joomla\CMS;
        class Factory {
            public static string $languageTag = "en-GB";
            private static $container;
            public static function getContainer() {
                if (!self::$container) {
                    self::$container = new class {
                        public function get(string $id) {
                            throw new \RuntimeException("No container available in test context: " . $id);
                        }
                    };
                }
                return self::$container;
            }
            public static function getApplication() {
                return new class {
                    public function getDocument() {
                        return new class {
                            public function getWebAssetManager() {
                                return new class {
                                    public function useStyle(string $name) { return $this; }
                                    public function useScript(string $name) { return $this; }
                                };
                            }
                        };
                    }
                    public function getLanguage() {
                        return new class {
                            public function getTag(): string { return \Joomla\CMS\Factory::$languageTag; }
                        };
                    }
                };
            }
            public static function getDate() {
                return new class {
                    public function toSql(): string { return date("Y-m-d H:i:s"); }
                };
            }
        }
    ');
}

// Stub Joomla\Registry\Registry if not available
if (!class_exists(\Joomla\Registry\Registry::class)) {
    eval('
        namespace Joomla\Registry;
        class Registry {
            private array $data;
            public function __construct(array|string $data = []) {
                if (is_string($data)) {
                    $data = json_decode($data, true) ?? [];
                }
                $this->data = $data;
            }
            public function get(string $path, $default = null) {
                return $this->data[$path] ?? $default;
            }
            public function set(string $path, $value): self {
                $this->data[$path] = $value;
                return $this;
            }
        }
    ');
}

// Stub Joomla\CMS\Form\Field\GroupedlistField.
//
// BibleTranslationField extends it, so without this the class cannot be
// reflected and any contract test covering the whole library has to skip it --
// which is the one thing such a test must not do quietly.
if (!class_exists(\Joomla\CMS\Form\Field\GroupedlistField::class)) {
    eval('
        namespace Joomla\CMS\Form\Field;
        class GroupedlistField {
            protected $type = "Groupedlist";
            protected function getGroups() { return []; }
        }
    ');
}

// Session::checkToken() answers what a test sets in $tokenValid: true models a
// request carrying the token the page handed out, which every visitor has.
// $tokenOnlyIn narrows that to one request method, as Joomla does, since a
// token in the query string is not one in the POST body. $tokenAsked lists the
// methods the code under test checked, in order.
if (!class_exists(\Joomla\CMS\Session\Session::class)) {
    eval('
        namespace Joomla\CMS\Session;
        class Session {
            public static bool $tokenValid = false;
            public static ?string $tokenOnlyIn = null;
            public static array $tokenAsked = [];
            public static function checkToken($method = "post"): bool {
                self::$tokenAsked[] = $method;
                return self::$tokenValid && (self::$tokenOnlyIn === null || self::$tokenOnlyIn === $method);
            }
        }
    ');
}

// FormField, so the fields that extend it can be loaded and their static
// helpers called. Rendering a field still needs a real Joomla form.
if (!class_exists(\Joomla\CMS\Form\FormField::class)) {
    eval('
        namespace Joomla\CMS\Form;
        abstract class FormField {
            protected $type;
        }
    ');
}

// PluginHelper::isEnabled() answers from $enabled, a list of "type/element"
// pairs a test sets.
if (!class_exists(\Joomla\CMS\Plugin\PluginHelper::class)) {
    eval('
        namespace Joomla\CMS\Plugin;
        class PluginHelper {
            public static array $enabled = [];
            public static function isEnabled($type, $plugin = null): bool { return \\in_array($type . "/" . $plugin, self::$enabled, true); }
        }
    ');
}

// PasswordField, so ApiKeyField can be rendered. setup() takes the field's XML
// and value; getLayoutData() and getInput() follow core's shape closely enough
// to show what value and hint reach the input.
if (!class_exists(\Joomla\CMS\Form\Field\PasswordField::class)) {
    eval('
        namespace Joomla\CMS\Form\Field;
        class PasswordField extends \Joomla\CMS\Form\FormField {
            protected $type = "Password";
            protected $element;
            protected $value;
            protected $name;
            protected $id;
            protected $hint = "";
            protected $maxLength;
            protected $autocomplete;
            public function setup(\SimpleXMLElement $element, $value, $group = null) {
                $this->element = $element;
                $this->value   = $value;
                $fieldName     = (string) $element["name"];
                $this->name    = $group ? "jform[" . $group . "][" . $fieldName . "]" : "jform[" . $fieldName . "]";
                $this->id      = $group ? "jform_" . $group . "_" . $fieldName : "jform_" . $fieldName;
                $this->hint    = (string) $element["hint"];
                $this->maxLength = 99;
                return true;
            }
            protected function getLayoutData() {
                return ["name" => $this->name, "id" => $this->id, "value" => $this->value, "hint" => $this->hint];
            }
            protected function getInput() {
                $data = $this->getLayoutData();
                return "<input type=\"password\" name=\"" . htmlspecialchars((string) $data["name"], ENT_QUOTES)
                    . "\" id=\"" . htmlspecialchars((string) $data["id"], ENT_QUOTES)
                    . "\" value=\"" . htmlspecialchars((string) $data["value"], ENT_QUOTES)
                    . "\" placeholder=\"" . htmlspecialchars((string) $data["hint"], ENT_QUOTES) . "\">";
            }
            public function render(): string {
                return $this->getInput();
            }
        }
    ');
}
