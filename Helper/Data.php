<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Helper;

use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;

use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Backend\Model\Session\Quote;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\State;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;

/**
 * Helper providing configuration access, logging and common utilities
 * used across the Sogecommerce Magento 2 module.
 */
class Data extends \Magento\Framework\App\Helper\AbstractHelper
{
    const METHOD_CODE = 'sogecommerce_embedded';
    const LAST_REAL_ID = 'sogecommerce_last_real_id';

    public static $abandonedStatuses = [
        'ABANDONED',
        'EXPIRED'
    ];

    /**
     * @var string The default context mode (TEST or PRODUCTION)
     */
    private static $CTX_MODE = 'TEST';

    /**
     * @var string The CMS identifier for tracking
     */
    private static $CMS_IDENTIFIER = 'Magento_Embedded_2.x';

    /**
     * @var string The support contact information
     */
    private static $SUPPORT_EMAIL = 'https://support.lyra.com/hc/fr/requests/new';

    /**
     * @var string The current plugin version
     */
    private static $PLUGIN_VERSION = '1.0.1';

    /**
     * @var string The REST API base URL
     */
    private static $REST_URL = 'https://api-sogecommerce.societegenerale.eu/api-payment/';

    /**
     * @var string The static resources base URL
     */
    private static $STATIC_URL = 'https://static-sogecommerce.societegenerale.eu/static/';

    /**
     * @var string The epsilon resources path
     */
    private static $EPSILON_PATH = 'js/epsilon/stable/';

    /**
     * @var string The default language
     */
    private static $LANGUAGE = 'fr';

    /**
     * Store manager instance.
     *
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    protected $storeManager;

    /**
     * Module logger.
     *
     * @var \Lyranetwork\SogecommerceEmbedded\Model\Logger\Sogecommerce
     */
    protected $logger;

    /**
     * Application state.
     *
     * @var \Magento\Framework\App\State
     */
    protected $appState;

    /**
     * Remote address helper.
     *
     * @var \Magento\Framework\HTTP\PhpEnvironment\RemoteAddress
     */
    protected $remoteAddress;

    /**
     * Magento product metadata provider.
     *
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    protected $productMetadata;

    /**
     * Frontend checkout session.
     *
     * @var \Magento\Checkout\Model\Session
     */
    protected $checkoutSession;

    /**
     * Backend quote session.
     *
     * @var \Magento\Backend\Model\Session\Quote
     */

    protected $backendSession;
    /**
     * Search criteria builder.
     *
     * @var \Magento\Framework\Api\SearchCriteriaBuilder $searchCriteriaBuilder
     */
    protected $searchCriteriaBuilder;

    /**
     * Order repository.
     *
     * @var \Magento\Sales\Api\OrderRepositoryInterface
     */
    protected $orderRepository;

    /**
     * Payment helper.
     *
     * @var \Magento\Payment\Helper\Data
     */
    protected $paymentHelper;

    /**
     * @var \Magento\Sales\Model\Order\Payment\Transaction\Repository
     */
    protected $transactionRepository;

    /**
     * @var \Magento\Framework\App\MaintenanceMode
     */
    protected $maintenanceMode;

    /**
     * @var \Magento\Framework\Locale\ResolverInterface
     */
    protected $localeResolver;

    /**
     * @var \Magento\Framework\Filesystem
     */
    protected $filesystem;

    /**
     * @var \Magento\Framework\Filesystem\Io\File
     */
    protected $file;

    /**
     * @var \Magento\Framework\View\Asset\Repository $assetRepo
     */
    protected $assetRepo;

    /**
     * Data constructor.
     *
     * @param \Magento\Framework\App\Helper\Context $context Helper context
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager Store manager
     * @param \Lyranetwork\SogecommerceEmbedded\Model\Logger\Sogecommerce $logger Module logger
     * @param \Magento\Framework\App\State $appState Application state
     * @param \Magento\Framework\HTTP\PhpEnvironment\RemoteAddress $remoteAddress Remote address helper
     * @param \Magento\Framework\App\ProductMetadataInterface $productMetadata Product metadata provider
     * @param \Magento\Checkout\Model\Session $checkoutSession Frontend checkout session
     * @param \Magento\Backend\Model\Session\Quote $backendSession Backend quote session
     * @param \Magento\Framework\Api\SearchCriteriaBuilder $searchCriteriaBuilder Search criteria builder
     * @param \Magento\Sales\Api\OrderRepositoryInterface $orderRepository Order repository
     * @param \Magento\Payment\Helper\Data $paymentHelper Payment helper
     * @param \Magento\Sales\Model\Order\Payment\Transaction\Repository $transactionRepository Transaction repository
     * @param \Magento\Framework\App\MaintenanceMode $maintenanceMode Maintenance mode checker
     * @param \Magento\Framework\Locale\ResolverInterface $localeResolver
     * @param \Magento\Framework\Filesystem $filesystem
     * @param \Magento\Framework\Filesystem\Io\File $file
     * @param \Magento\Framework\View\Asset\Repository $assetRepo
    **/

    public function __construct(
        \Magento\Framework\App\Helper\Context $context,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        \Lyranetwork\SogecommerceEmbedded\Model\Logger\Sogecommerce $logger,
        \Magento\Framework\App\State $appState,
        \Magento\Framework\HTTP\PhpEnvironment\RemoteAddress $remoteAddress,
        \Magento\Framework\App\ProductMetadataInterface $productMetadata,
        \Magento\Checkout\Model\Session $checkoutSession,
        \Magento\Backend\Model\Session\Quote $backendSession,
        \Magento\Framework\Api\SearchCriteriaBuilder $searchCriteriaBuilder,
        \Magento\Sales\Api\OrderRepositoryInterface $orderRepository,
        \Magento\Payment\Helper\Data $paymentHelper,
        \Magento\Sales\Model\Order\Payment\Transaction\Repository $transactionRepository,
        \Magento\Framework\App\MaintenanceMode $maintenanceMode,
        \Magento\Framework\Locale\ResolverInterface $localeResolver,
        \Magento\Framework\Filesystem $filesystem,
        \Magento\Framework\Filesystem\Io\File $file,
        \Magento\Framework\View\Asset\Repository $assetRepo
    ) {
        parent::__construct($context);

        $this->storeManager = $storeManager;
        $this->logger = $logger;
        $this->appState = $appState;
        $this->remoteAddress = $remoteAddress;
        $this->productMetadata = $productMetadata;
        $this->checkoutSession = $checkoutSession;
        $this->backendSession = $backendSession;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->orderRepository = $orderRepository;
        $this->paymentHelper = $paymentHelper;
        $this->transactionRepository = $transactionRepository;
        $this->maintenanceMode = $maintenanceMode;
        $this->localeResolver = $localeResolver;
        $this->filesystem = $filesystem;
        $this->file = $file;
        $this->assetRepo = $assetRepo;
    }

    /**
     * Retrieves the default value of a static property by name.
     *
     * @param string $name The name of the static property to retrieve
     * @return string The property value, or an empty string if not found
     */
    public static function getDefault(string $name): string
    {
        if (! isset(self::${$name})) {
            return '';
        }

        return self::${$name};
    }

    /**
     * Returns the URL to Sogecommerce epsilon static resources.
     *
     * @return string
     */
    public static function getEpsilonUrl(): string
    {
        return self::$STATIC_URL . self::$EPSILON_PATH;
    }

    /**
     * Build the contrib string used to identify the CMS and versions.
     *
     * Format: Magento_Embedded_2.x_PLUGIN_VERSION/MagentoVersion/PHPShortVersion
     *
     * @return string
     */
    public function getContrib(): string
    {
        $contrib = self::getDefault('CMS_IDENTIFIER') . '_' . self::getDefault('PLUGIN_VERSION');

        // Will return the Magento version.
        $cmsVersion = $this->productMetadata->getVersion();

        return $contrib . '/' . $cmsVersion . '/' . SogecommerceApi::shortPhpVersion();
    }

    /**
     * Returns the configured public key for the current context.
     *
     * @param int|string|null $storeId Optional store identifier (defaults to current store)
     *
     * @return string
     */
    public function getPublicKey($storeId = null): string
    {
        return $this->getKey('public', $storeId);
    }

    /**
     * Returns the private API key for the current context.
     *
     * @param int|string|null $storeId Optional store identifier (defaults to current store)
     *
     * @return string
     */
    public function getPrivateKey($storeId = null): string
    {
        return $this->getKey('private', $storeId);
    }

    /**
     * Returns the SHA256 key for the current context.
     *
     * @param int|string|null $storeId Optional store identifier (defaults to current store)
     *
     * @return string
     */
    public function getReturnKey($storeId = null): string
    {
        return $this->getKey('sha', $storeId);
    }

    /**
     * Returns the configured shop Id of the active model.
     *
     * @param int|string|null $storeId Optional store identifier (defaults to current store)
     *
     * @return string|null
     */
    public function getShopId($storeId = null): ?string
    {
        $activeModel = $this->getActiveModel($storeId);

        return $activeModel['shopConfig']['shopId'] ?? null;
    }

    /**
     * Returns the currently active payment model configuration.
     *
     * @return array<string,mixed>|null Active model data or null if none
     */
    public function getActiveModel($storeId = null): ?array
    {
        $widget = $this->getCommonConfigData('models', $storeId);
        if (empty($widget)) {
            return null;
        }

        $formConfig = json_decode($widget, true);
        if (! is_array($formConfig)) {
            return null;
        }

        $activeId = $formConfig['activeModel'] ?? null;
        $models = $formConfig['models'] ?? null;

        if (! $activeId || ! $models || ! is_array($models)) {
            return null;
        }

        $indexedModels = array_column($models, null, 'id');

        return $indexedModels[$activeId] ?? null;
    }

    /**
     * Shortcut method to get general module configuration.
     *
     * @param string $field Configuration field
     * @param int|string|null|\Magento\Store\Model\Store $storeId Optional scope identifier
     *
     * @return mixed The configuration value (trimmed if string)
     */
    public function getCommonConfigData(string $field, $storeId = null): mixed
    {
        if ($storeId === null && $this->isBackend()) {
            if ($this->_request->getParam('section', null) === 'payment') {
                $configWebsiteId = $this->_request->getParam('website', null);
                $configStoreId = $this->_request->getParam('store', null);
                if (! empty($configWebsiteId)) {
                    $scope = ScopeInterface::SCOPE_WEBSITE;
                    $storeId = $configWebsiteId;
                } elseif (! empty($configStoreId)) {
                    $scope = ScopeInterface::SCOPE_STORE;
                    $storeId = $configStoreId;
                } else {
                    $scope = 'default';
                }
            } else {
                $scope = ScopeInterface::SCOPE_STORE;
                $storeId = $this->getCheckoutStoreId();
            }
        } else {
            $scope = ScopeInterface::SCOPE_STORE;
        }

        $value = $this->scopeConfig->getValue('payment/sogecommerce_embedded/' . $field, $scope, $storeId);

        return is_string($value) ? trim($value) : $value;
    }

    /**
     * Logs a message with contextual metadata (caller, IP, plugin version).
     *
     * @param string $message Message to log
     * @param string $level PSR-3 log level constant
     *
     * @return void
     */
    public function log(string $message, $level = \Psr\Log\LogLevel::INFO): void
    {
        $currentMethod = $this->getCallerMethod();
        $version = self::getDefault('PLUGIN_VERSION');
        $ipAddress = "[IP = {$this->getIpAddress()}]";

        $log = 'sogecommerce ' . $version;
        $log .= ' - ' . $currentMethod;
        $log .= ' : ' . $message;
        $log .= ' ' . $ipAddress;

        $this->logger->log($level, $log);
    }

    /**
     * Return checkout session.
     *
     * @return \Magento\Checkout\Model\Session|\Magento\Backend\Model\Session\Quote
     */
    public function getCheckout(): \Magento\Framework\Session\SessionManagerInterface
    {
        return $this->isBackend() ? $this->backendSession : $this->checkoutSession;
    }

    /**
     * Returns the current context mode from configuration (e.g., TEST or PRODUCTION).
     *
     * @return string|null Lowercase context mode or null if not configured
     */
    public function getContextMode($storeId = null): ?string
    {
        $activeModel = $this->getActiveModel($storeId);

        return strtolower($activeModel['shopMode'] ?? $this::getDefault('CTX_MODE'));
    }

    /**
     * Return current checkout quote.
     *
     * @return \Magento\Quote\Model\Quote
     */
    public function getCheckoutQuote(): \Magento\Quote\Model\Quote
    {
        $session = $this->getCheckout();

        return $session->getQuote();
    }

    /**
     * Retrieve an order by its increment ID (order number).
     *
     * @param string|int $incrementId
     *
     * @return \Magento\Sales\Api\Data\OrderInterface|null
     */
    public function getOrderByIncrementId($incrementId): ?\Magento\Sales\Api\Data\OrderInterface
    {
        $searchCriteria = $this->searchCriteriaBuilder->addFilter('increment_id', $incrementId, 'eq')->create();

        $orderList = $this->orderRepository->getList($searchCriteria)->getItems();
        if (empty($orderList)) {
            return null;
        }

        return reset($orderList);
    }

    /**
     * Retrieve an order by its entity ID.
     *
     * @param int $orderId
     *
     * @return \Magento\Sales\Api\Data\OrderInterface
     */
    public function getOrderById(int $orderId): \Magento\Sales\Api\Data\OrderInterface
    {
        return $this->orderRepository->get($orderId);
    }

    /**
     * Return logged in customer model data.
     *
     * @param \Magento\Customer\Model\Session $customerSession Active customer session
     *
     * @return \Magento\Customer\Api\Data\CustomerInterface|false Customer data model, or false when not logged in
     */
    public function getCurrentCustomer(\Magento\Customer\Model\Session $customerSession)
    {
        // Customer not logged in.
        if (! $customerSession->isLoggedIn()) {
            return false;
        }

        // Customer has not gateway identifier.
        $customer = $customerSession->getCustomer();
        if (! $customer || ! $customer->getId()) {
            return false;
        }

        return $customer->getDataModel();
    }

    /**
     * Return the current store instance.
     *
     * @return \Magento\Store\Api\Data\StoreInterface
     */
    public function getCurrentStore()
    {
        return $this->storeManager->getStore();
    }

    /**
     * Return user's IP Address.
     *
     * @return string
     */
    public function getIpAddress(): string
    {
        return $this->remoteAddress->getRemoteAddress() ?? '';
    }

    /**
     * Return current checkout store ID.
     *
     * @return int
     */
    public function getCheckoutStoreId(): int
    {
        return $this->getCheckout()->getStoreId();
    }

    /**
     * Retrieve the list of transactions for a given order filtered by transaction type.
     *
     * @param string $transactionType Transaction type (e.g. TransactionInterface::TYPE_CAPTURE)
     * @param int    $orderId         Order entity ID
     *
     * @return \Magento\Sales\Api\Data\TransactionInterface[]
     */
    public function getTransactionsList($transactionType, $orderId): array
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter(TransactionInterface::ORDER_ID, $orderId, 'eq')
            ->addFilter(TransactionInterface::TXN_TYPE, $transactionType, 'eq')
            ->create();

        return $this->transactionRepository->getList($searchCriteria)->getItems();
    }

    /**
     * Return the IPN (Instant Payment Notification) callback URL.
     *
     * The path is retrieved from the module configuration and resolved
     * to an absolute, HTTPS-secured store URL.
     *
     * @return string Absolute notify URL
     */
    public function getNotifyUrl(): string
    {
        $path = $this->scopeConfig->getValue('payment/sogecommerce_embedded/notify_url') ?? '';

        return $this->_getUrl('', ['_direct' => $path, '_secure' => true]);
    }

    /**
     * Return the payment response (return) URL.
     *
     * This is the URL to which the payment gateway redirects the customer
     * after completing the payment flow.
     *
     * @return string Absolute return URL
     */
    public function getReturnUrl(): string
    {
        return $this->_getUrl('sogecommerce_embedded/payment/response', ['_secure' => true]);
    }

    /**
     * Return true if the Magento shop is currently in maintenance mode.
     *
     * The check is performed against the current visitor's IP address so that
     * whitelisted IPs can still access the store during maintenance.
     *
     * @return bool
     */
    public function isMaintenanceMode(): bool
    {
        return $this->maintenanceMode->isOn($this->getIpAddress());
    }

    /**
     * Retrieve the order associated with a given quote ID.
     *
     * Returns the first matching order, or null when no order has been
     * placed from the provided quote yet.
     *
     * @param int|string $quoteId Quote entity ID
     *
     * @return \Magento\Sales\Api\Data\OrderInterface|null
     */
    public function getOrderByQuoteId($quoteId): ?\Magento\Sales\Api\Data\OrderInterface
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('quote_id', $quoteId)
            ->create();

        $items = $this->orderRepository->getList($searchCriteria)->getItems();

        return ! empty($items) ? reset($items) : null;
    }

    /**
     * Return the current locale string in BCP 47 format (e.g. "en-US").
     *
     * @return string Locale code with hyphen separator
     */
    public function getLocale(): string
    {
        $locale = $this->localeResolver->getLocale();

        return str_replace('_', '-', $locale);
    }

    /**
     * Return the two-letter ISO language code for the currfrt locale.
     *
     * Falls back to the configured default language whfr the resolved locale
     * is not supported by the payment gateway.
     *
     * @return string Two-letter lowercase language code (e.g. "fr", "fr")
     */
    public function getLanguage(): string
    {
        $lang = strtolower(substr($this->getLocale(), 0, 2));
        if (! SogecommerceApi::isSupportedLanguage($lang)) {
            $lang = self::getDefault('LANGUAGE');
        }

        return $lang;
    }

    /**
     * Return the public URL of a module image asset, or false if the file does not exist.
     *
     * @param string $name Image file name (e.g. 'module-logo.png')
     *
     * @return string|false Public asset URL or false when the file cannot be found
     */
    public function getLogoImageSrc(string $name): string|false
    {
        // Default logo from the installed plugin.
        $asset = $this->assetRepo->createAsset('Lyranetwork_SogecommerceEmbedded::images/' . $name);

        if ($this->isPublishFileImageExists($asset->getRelativeSourceFilePath())) {
            return $this->getViewFileUrl('Lyranetwork_SogecommerceEmbedded::images/' . $name);
        }

        return false;
    }

    /**
     * Return the public URL for a view asset file.
     *
     * @param string               $fileId View file identifier (e.g. 'Module::images/file.png')
     * @param array<string, mixed> $params Optional URL parameters
     *
     * @return string Absolute public URL of the asset
     */
    public function getViewFileUrl(string $fileId, array $params = []): string
    {
        try {
            return $this->assetRepo->getUrlWithParams($fileId, $params);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            $this->logger->critical($e);
            return $this->_getUrl('', [
                '_direct' => 'core/index/notFound'
            ]);
        }
    }

    /**
     * Return true file exists.
     *
     * @param string $file
     * @param bool $onlyFile
     * @return bool
     */
    public function fileExists($file, $onlyFile = true): bool
    {
        return $this->file->fileExists($file, $onlyFile);
    }

    /**
     * Check if image file is uploaded to media directory.
     *
     * @param string $fileName File name relative to the media images directory
     *
     * @return bool True when the file exists in the media directory
     */
    public function isUploadFileImageExists(string $fileName): bool
    {
        $filePath = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath('/images/' . $fileName);

        return $this->fileExists($filePath);
    }

    /**
     * Check if image file is published to pub/static directory.
     *
     * @param string $fileName File name relative to the pub/static directory
     *
     * @return bool True when the file exists in the pub/static directory
     */
    public function isPublishFileImageExists(string $fileName): bool
    {
        $filePath = $this->filesystem->getDirectoryRead(DirectoryList::STATIC_VIEW)->getAbsolutePath($fileName);

        return $this->fileExists($filePath);
    }

    /**
     * Indicates whether one-click (customer wallet) is enabled in configuration.
     *
     * @return bool
     */
    public function isOneClickActive(): bool
    {
        $activeModel = $this->getActiveModel();

        return ($activeModel['shopConfig']['wsData']['formAction'] ?? '') === 'CUSTOMER_WALLET';
    }

    /**
     * Retrieve a key (public/private/sha) depending on context mode and active model.
     *
     * @param string               $type    Key type: 'public', 'private', or 'sha'
     * @param int|string|null      $storeId Optional store identifier
     *
     * @return string The key value, or an empty string if not available
     */
    private function getKey(string $type, $storeId): string
    {
        $activeModel = $this->getActiveModel($storeId);
        $ctxMode = $this->getContextMode($storeId);

        return $activeModel['shopConfig']['keys'][$ctxMode][$type . 'Key'] ?? '';
    }

    /**
     * Return true if this is a backend session.
     *
     * @return bool
     */
    private function isBackend(): bool
    {
        return $this->appState->getAreaCode() === \Magento\Backend\App\Area\FrontNameResolver::AREA_CODE;
    }

    /**
     * Find the name of the method that called the log method.
     *
     * @return string|null
     */
    private function getCallerMethod(): ?string
    {
        $traces = debug_backtrace();

        if (isset($traces[2])) {
            return $traces[2]['class'] . '::' . $traces[2]['function'];
        }

        return null;
    }
}