<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\DBAL\Connection;
use Doctrine\ORM\OptimisticLockException;
use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentBusyException;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLockedException;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\DocumentPositions;
use Nuevo5\Components\Document\LogoText;
use Nuevo5\Components\Document\PreparedCorrection;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\Components\Pdf\DocumentLanguage;
use Nuevo5\Components\Template\StoredTemplates;
use Nuevo5\Math\Rounding;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Shopware\Bundle\AttributeBundle\Service\DataLoader;
use Shopware\Bundle\OrderBundle\Service\OrderListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Model\Exception\ModelNotFoundException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\NumberRangeIncrementerInterface;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Components\Theme\PathResolver;
use Shopware\Models\Attribute\Document as DocumentAttribute;
use Shopware\Models\Order\Document\Document;
use Shopware\Models\Shop\Currency;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;

/**
 * Shopware document generator
 */
class Shopware_Components_Document extends Enlight_Class implements Enlight_Hook
{
    /**
     * The sample positions are repeated at most this often in the preview with several pages
     */
    private const MAX_SAMPLE_POSITIONS = 1000;

    /**
     * Object from Type Model\Order
     *
     * @var Shopware_Models_Document_Order
     */
    public $_order;

    /**
     * Shopware Template Object (Smarty)
     *
     * @var Enlight_Template_Manager
     */
    public $_template;

    /**
     * Shopware View Object (Smarty)
     *
     * @var Smarty_Data
     */
    public $_view;

    /**
     * Configuration
     *
     * @var array
     */
    public $_config;

    /**
     * Define output
     *
     * @var string html,pdf,return
     */
    public $_renderer = 'html';

    /**
     * Are properties already assigned to smarty?
     *
     * @var bool
     */
    public $_valuesAssigend = false;

    /**
     * Does this document support the creation of multiple documents of the same type instead of overwriting
     * existing ones?
     *
     * @var bool
     */
    public $_allowMultipleDocuments = false;

    /**
     * Subshop-Configuration
     *
     * @var array
     */
    public $_subshop;

    /**
     * Path to load templates from
     *
     * @var string
     */
    public $_defaultPath = 'templates/Bare';

    /**
     * Generate preview only
     *
     * @var bool
     */
    public $_preview = false;

    /**
     * Preview with sample data only: shop whose language, currency and theme the document gets (default: the default shop)
     *
     * nuevo5: preview of the document settings in the Admin API
     *
     * @var int|null
     */
    public $_previewShopId;

    /**
     * Preview only: settings that are not saved yet, instead of the stored ones. "document" has columns of
     * s_core_documents, "elements" the value and style by element name, "translation" the texts of the shop
     * ("<name>_Value", "<name>_Style"; null: without translation).
     *
     * @var array{document?: array<string, string|int>, elements?: array<string, array{value?: string, style?: string}>, translation?: array<string, string|null>}
     */
    public $_previewDraft = [];

    /**
     * Preview only: gets name and text of an element and renders it instead of the template engine of the shop
     *
     * @var Closure|null
     */
    public $_previewElementRenderer;

    /**
     * Typ/ID of document [0,1,2,3] - s_core_documents
     *
     * @var int
     */
    public $_typID;

    /**
     * Document-Metadata / Properties
     *
     * @var ArrayObject
     */
    public $_document;

    /**
     * Invoice / Document number
     *
     * @var int|string|null
     */
    public $_documentID;

    /**
     * Primary key of the created document row (s_order_documents)
     *
     * @var int|null
     */
    public $_documentRowID;

    /**
     * Hash of the created document row (s_order_documents.hash), will be used as filename when preview is false
     *
     * @var string|null
     */
    public $_documentHash;

    /**
     * Invoice ID for reference in shipping documents etc.
     *
     * @var string|null
     */
    public $_documentBid;

    /**
     * Ref to the translation component
     *
     * @var Shopware_Components_Translation
     */
    public $translationComponent;

    /**
     * nuevo5: invoice and positions of a cancellation or credit note
     */
    private ?PreparedCorrection $correction = null;

    /**
     * nuevo5: the document replaced an existing one (delivery notes only)
     */
    private bool $replacesDocument = false;

    /**
     * nuevo5: render() writes the PDF, see {@see self::renderFile()}
     */
    private bool $writesFile = false;

    /**
     * nuevo5: hash of the replaced document, whose files are deleted once the new ones are saved
     */
    private string $replacedHash = '';

    /**
     * Static function to initiate document class
     *
     * @param int   $orderID    s_order.id
     * @param int   $documentID s_core_documents.id
     * @param array $config     - configuration array, for possible values see backend\document controller
     *
     * @throws Enlight_Exception
     *
     * @return Shopware_Components_Document
     */
    public static function initDocument($orderID, $documentID, array $config = [])
    {
        if (empty($orderID)) {
            $config['_preview'] = true;
        }

        /** @var Shopware_Components_Document $document */
        $document = Enlight_Class::Instance('Shopware_Components_Document');

        $config = Shopware()->Container()->get('events')->filter(
            'Shopware_Models_Order_Document_Filter_Config',
            $config,
            [
                'subject' => $document,
                'orderID' => $orderID,
                'documentID' => $documentID,
            ]
        );

        // nuevo5: a cancellation or credit note has the positions of its invoice, or the chosen parts of them
        $correction = empty($orderID) || !empty($config['_previewSample'])
            ? null
            : Shopware()->Container()->get(DocumentCorrections::class)->prepare((int) $orderID, (int) $documentID, $config);
        if ($correction !== null) {
            $config = $correction->config($config);
        }

        /** @var Shopware_Models_Document_Order $documentOrder */
        $documentOrder = Enlight_Class::Instance('Shopware_Models_Document_Order', [$orderID, $config]);
        // A plugin that chooses the positions of the document itself keeps its choice
        if ($correction !== null && $correction->content !== null && ($correction->chosen || !$documentOrder->isChangedByPlugin())) {
            $documentOrder->useDocumentContent($correction->content);
        }
        $document->correction = $correction;

        $document->setOrder($documentOrder);

        $document->setConfig($config);

        $document->setDocumentId($documentID);
        if (!empty($orderID)) {
            $document->_subshop = Shopware()->Db()->fetchRow(
                "SELECT
                     s.id,
                     m.document_template_id as doc_template_id,
                     m.template_id as template_id,
                     (SELECT CONCAT('templates/', template) FROM s_core_templates WHERE id = m.document_template_id) as doc_template,
                     (SELECT CONCAT('templates/', template) FROM s_core_templates WHERE id = m.template_id) as template,
                     s.id as isocode,
                     s.locale_id as locale
                 FROM s_order, s_core_shops s
                 LEFT JOIN s_core_shops m
                     ON m.id=s.main_id
                     OR (s.main_id IS NULL AND m.id=s.id)
                 WHERE s_order.language = s.id
                 AND s_order.id = ?",
                [$orderID]
            );

            if (empty($document->_subshop['doc_template'])) {
                $document->setTemplate($document->_defaultPath);
            }

            if (empty($document->_subshop['id'])) {
                throw new Enlight_Exception(sprintf('Could not load template path for order "%s"', $orderID));
            }
            if (!empty($config['_allowMultipleDocuments'])) {
                $document->_allowMultipleDocuments = $config['_allowMultipleDocuments'];
            }
        } else {
            $document->_subshop = Shopware()->Db()->fetchRow("
            SELECT
                s.id,
                s.document_template_id as doc_template_id,
                s.template_id,
                (SELECT CONCAT('templates/', template) FROM s_core_templates WHERE id = s.document_template_id) as doc_template,
                (SELECT CONCAT('templates/', template) FROM s_core_templates WHERE id = s.template_id) as template,
                s.id as isocode,
                s.locale_id as locale
            FROM s_core_shops s
            WHERE s.default = 1
            ");
            if ($document->_previewShopId !== null) {
                $document->_subshop = $document->previewShop((int) $document->_previewShopId);
            }

            if (empty($document->_subshop['doc_template'])) {
                $document->setTemplate($document->_defaultPath);
                $document->_subshop['doc_template'] = $document->_defaultPath;
            }
        }

        $document->setTranslationComponent();
        $document->initTemplateEngine();

        return $document;
    }

    /**
     * Start renderer / pdf-generation
     *
     * @param string $_renderer optional define renderer (pdf,html,return)
     *
     * @throws DocumentBusyException                                                     if another request is creating or deleting documents of the order for too long
     * @throws DocumentLockedException                                                   if the order has an accounting document of the type already
     * @throws CorrectionException                                                       if more is cancelled or credited than is left of the invoice
     * @throws Enlight_Event_Exception
     * @throws \Symfony\Component\DependencyInjection\Exception\InvalidArgumentException
     */
    public function render($_renderer = '')
    {
        if (!empty($_renderer)) {
            $this->_renderer = $_renderer;
        }

        if ($this->_renderer === 'pdf' && !$this->_preview && $this->_order instanceof Shopware_Models_Document_Order) {
            $this->renderFile();

            return;
        }

        $html = $this->renderHtml();

        if ($this->_renderer === 'html' || !$this->_renderer) {
            echo $html;
        } elseif ($this->_renderer === 'pdf') {
            $this->outputPdf($this->renderPdf($html));
        }
    }

    /**
     * HTML of the document (assigns the values first, which saves the document unless it is a preview).
     *
     * nuevo5: split off render(), so that callers can get the document without output and exit (Admin API, C3b6).
     *
     * @throws Enlight_Event_Exception
     */
    public function renderHtml(): string
    {
        if ($this->_valuesAssigend == false) {
            $this->assignValues();
        }

        if (!empty($this->_subshop['doc_template_id'])) {
            $template = Shopware()->Container()->get(ModelManager::class)->find(Template::class, $this->_subshop['doc_template_id']);

            $inheritance = Shopware()->Container()->get('theme_inheritance')->getTemplateDirectories($template);
            $this->_template->setTemplateDir($inheritance);
        }

        $html = $this->_template->fetch('documents/' . $this->_document['template'], $this->_view);

        /** @var Enlight_Event_EventManager $eventManager */
        $eventManager = Shopware()->Container()->get('events');

        return (string) $eventManager->filter('Shopware_Components_Document_Render_FilterHtml', $html, [
            'subject' => $this,
        ]);
    }

    /**
     * PDF of the given HTML of the document, with the margins of the document type.
     *
     * nuevo5: split off render(), see renderHtml().
     *
     * @throws Enlight_Event_Exception
     */
    public function renderPdf(string $html): string
    {
        /** @var Enlight_Event_EventManager $eventManager */
        $eventManager = Shopware()->Container()->get('events');
        $defaultConfig = Shopware()->Container()->getParameter('shopware.mpdf.defaultConfig');
        $defaultConfig = $eventManager->filter(
            'Shopware_Components_Document_Render_FilterMpdfConfig',
            $defaultConfig,
            [
                'template' => $this->_document['template'],
                'document' => $this->_document,
            ]
        );
        $mpdfConfig = array_replace_recursive(
            $defaultConfig,
            [
                'margin_left' => $this->_document['left'],
                'margin_right' => $this->_document['right'],
                'margin_top' => $this->_document['top'],
                'margin_bottom' => $this->_document['bottom'],
            ]
        );

        // nuevo5: language for screen readers; a template with its own lang attribute keeps it
        $locale = Shopware()->Container()->get(Connection::class)->fetchOne('SELECT locale FROM s_core_locales WHERE id = ?', [(int) ($this->_subshop['locale'] ?? 0)]);
        $html = DocumentLanguage::declare($html, (string) $locale);

        // nuevo5: Dompdf instead of mPDF (licence); the mPDF configuration format is kept.
        return Shopware()->Container()->get('shopware.pdf.html_renderer')->render($html, $mpdfConfig);
    }

    /**
     * Assign configuration / data to template
     */
    public function assignValues()
    {
        $this->loadConfiguration4x();

        if (!empty($this->_config['bid'])) {
            $this->_documentBid = $this->_config['bid'];
        } elseif ($this->_typID == DocumentLock::CANCELLATION_ID && $this->_order->id) {
            // nuevo5: without a given invoice, a cancellation cancels the newest one of the order
            $this->_documentBid = $this->newestInvoice((int) $this->_order->id);
        }

        // nuevo5: an invoice shows the amounts that are stored with it, a cancellation or credit note has them already
        if (!$this->isSample() && $this->_order->__get('id') && DocumentLock::isAccounting((string) ($this->_document['key'] ?? ''))) {
            $this->_order->alignAmounts();
        }

        if (!$this->_preview) {
            $this->saveDocument();
        }

        return $this->assignValues4x();
    }

    /**
     * Set template path
     *
     * @param string $path
     */
    public function setTemplate($path)
    {
        if (!empty($path)) {
            $this->_subshop['doc_template'] = $path;
        }
    }

    /**
     * @param string $renderer
     */
    public function setRenderer($renderer)
    {
        $this->_renderer = $renderer;
    }

    /**
     * Set type of document (0,1,2,3) > s_core_documents
     *
     * @param int $id
     */
    public function setDocumentId($id)
    {
        $this->_typID = $id;
    }

    /**
     * Get voucher (s_vouchers.id)
     *
     * @param int $id
     *
     * @return bool|mixed
     */
    public function getVoucher($id)
    {
        if (empty($id)) {
            return false;
        }

        // Check if voucher is available
        $sqlVoucher = 'SELECT s_emarketing_voucher_codes.id AS id, code, description, value, percental FROM s_emarketing_vouchers, s_emarketing_voucher_codes
         WHERE  modus = 1 AND (valid_to >= CURDATE() OR valid_to IS NULL)
         AND s_emarketing_voucher_codes.voucherID = s_emarketing_vouchers.id
         AND s_emarketing_voucher_codes.userID IS NULL
         AND s_emarketing_voucher_codes.cashed = 0
         AND s_emarketing_vouchers.id=?
         Limit 1
         ';

        $getVoucher = Shopware()->Db()->fetchRow($sqlVoucher, [$id]);
        if ($getVoucher['id']) {
            // Update Voucher and pass-information to template
            Shopware()->Db()->query('
            UPDATE s_emarketing_voucher_codes
            SET
                userID = ?
            WHERE
                id = ?
            ', [$this->_order->userID, $getVoucher['id']]);
            if ($this->_order->currency->factor != 1) {
                $getVoucher['value'] *= $this->_order->currency->factor;
            }
            if (!empty($getVoucher['percental'])) {
                $getVoucher['prefix'] = '%';
            } else {
                $getVoucher['prefix'] = $this->_order->currency->char;
            }
        }

        return $getVoucher;
    }

    /**
     * Get user_attributes (s_user_attributes)
     *
     * @param int $userID
     *
     * @throws Exception
     *
     * @return array
     */
    public function getUserAttributes($userID)
    {
        if (empty($userID)) {
            return [];
        }

        $service = Shopware()->Container()->get(DataLoader::class);

        return $service->load('s_user_attributes', $userID);
    }

    /**
     * Assign configuration / data to template, new template base
     */
    protected function assignValues4x()
    {
        if ($this->_preview == true) {
            $id = 12345;
        } else {
            $id = $this->_documentID;
        }

        $Document = $this->_document->getArrayCopy();
        if (empty($this->_config['date'])) {
            $this->_config['date'] = date('d.m.Y');
        }
        // nuevo5: the templates print these values as HTML, they are plain text
        $escape = static fn (mixed $value): mixed => \is_string($value) ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
        $Document = array_merge(
            $Document,
            [
                'comment' => $this->_config['docComment'],
                'id' => $id,
                'bid' => $escape($this->_documentBid),
                'date' => $escape($this->_config['date']),
                'deliveryDate' => $escape($this->_config['delivery_date']),
                // The "netto" config flag, if set to true, allows creating
                // netto documents for brutto orders. Setting it to false,
                // does not however create brutto documents for netto orders.
                'netto' => $this->_order->order->taxfree ? true : $this->_config['netto'],
                'nettoPositions' => $this->_order->order->net,
            ]
        );
        $Document['voucher'] = $this->getVoucher($this->_config['voucher']);
        // nuevo5: notice "Steuerschuldnerschaft des Leistungsempfängers" if reverse charge applies (Roadmap R3)
        $Document['nuevo5ReverseChargeNotice'] = Shopware()->Container()->get(EInvoiceService::class)->reverseChargeNotice($this);
        $this->_view->assign('Document', $Document);

        // Translate payment and dispatch depending on the order's language
        // and replace the default payment/dispatch text
        $dispatchId = $this->_order->order->dispatchID;
        $paymentId = $this->_order->order->paymentID;
        $translationPayment = $this->readTranslationWithFallback($this->_order->order->language, 'config_payment');
        $translationDispatch = $this->readTranslationWithFallback($this->_order->order->language, 'config_dispatch');

        if (isset($translationPayment[$paymentId])) {
            if (isset($translationPayment[$paymentId]['description'])) {
                $this->_order->payment->description = $translationPayment[$paymentId]['description'];
            }
            if (isset($translationPayment[$paymentId]['additionalDescription'])) {
                $this->_order->payment->additionaldescription = $translationPayment[$paymentId]['additionalDescription'];
            }
        }

        if (isset($translationDispatch[$dispatchId])) {
            if (isset($translationDispatch[$dispatchId]['dispatch_name'])) {
                $this->_order->dispatch->name = $translationDispatch[$dispatchId]['dispatch_name'];
            }
            if (isset($translationDispatch[$dispatchId]['dispatch_description'])) {
                $this->_order->dispatch->description = $translationDispatch[$dispatchId]['dispatch_description'];
            }
        }

        $this->_view->assign('Order', $this->_order->__toArray());
        $this->_view->assign('Containers', $this->_document->offsetGet('containers')->getArrayCopy());

        $order = clone $this->_order;

        $positions = $order->positions->getArrayCopy();

        $numbers = [];
        foreach ($positions as $product) {
            if (empty($product['modus'])) {
                $numbers[] = $product['articleordernumber'];
            }
        }

        $container = Shopware()->Container();
        /** @var ContextServiceInterface $context */
        $context = $container->get('shopware_storefront.context_service');
        $additionalDetails = $container->get(OrderListProductServiceInterface::class)->getList($numbers, $context->getShopContext());
        foreach ($positions as &$product) {
            if (empty($product['modus'])) {
                $product['meta'] = $additionalDetails[$product['articleordernumber']] ?? null;
            }
        }
        unset($product);

        // nuevo5: 0 is no valid length of a page
        $perPage = max(1, (int) $this->_document['pagebreak']);
        if (!empty($this->_config['_previewForcePagebreak'])) {
            $repeated = $positions;
            do {
                $positions = array_merge($positions, $repeated);
                // nuevo5: until there is a second page
            } while ($repeated !== [] && $this->isSample() && \count($positions) <= $perPage && \count($positions) < self::MAX_SAMPLE_POSITIONS);
        }

        $positions = array_chunk($positions, $perPage, true);
        $this->_view->assign('Pages', $positions);

        $user = [
            'shipping' => $order->shipping,
            'billing' => $order->billing,
            'additional' => [
                'countryShipping' => $order->shipping->country ?? null,
                'country' => $order->billing->country ?? null,
            ],
            // nuevo5: the customer of the sample data has no attributes; the id may belong to a real customer
            'attributes' => $this->isSample() ? [] : $this->getUserAttributes($order->userID),
        ];
        $this->_view->assign('User', $user);
    }

    /**
     * Loads translations including fallbacks
     *
     * @param string $languageId
     * @param string $type
     *
     * @return array
     */
    protected function readTranslationWithFallback($languageId, $type)
    {
        $fallbackLanguageId = Shopware()->Db()->fetchOne(
            'SELECT fallback_id FROM s_core_shops WHERE id = ?',
            [$languageId]
        );

        return $this->translationComponent->readBatchWithFallback($languageId, $fallbackLanguageId, $type);
    }

    /**
     * Load template / document configuration (s_core_documents / s_core_documents_box)
     */
    protected function loadConfiguration4x()
    {
        $id = $this->_typID;

        $this->_document = new ArrayObject(
            Shopware()->Db()->fetchRow(
                'SELECT * FROM s_core_documents WHERE id = ?',
                [$id],
                PDO::FETCH_ASSOC
            )
        );

        $draft = $this->_preview ? $this->_previewDraft : [];
        foreach ($draft['document'] ?? [] as $column => $value) {
            $this->_document->offsetSet($column, $value);
        }

        // Load Containers
        $containers = Shopware()->Db()->fetchAll(
            'SELECT * FROM s_core_documents_box WHERE documentID = ?',
            [$id],
            PDO::FETCH_ASSOC
        );

        foreach ($draft['elements'] ?? [] as $name => $element) {
            $names = array_column($containers, 'name');
            $index = array_search($name, $names, true);
            if ($index === false) {
                $containers[] = $element + ['documentID' => $id, 'name' => $name, 'value' => '', 'style' => ''];
                continue;
            }
            // Of two elements with the same name the last one counts
            foreach (array_keys($names, $name, true) as $index) {
                $containers[$index] = $element + $containers[$index];
            }
        }

        $translation = $this->translationComponent->read($this->_order->order->language, 'documents');
        if (!empty($draft['translation'])) {
            $translation[$id] = $draft['translation'] + ($translation[$id] ?? []);
        }
        $this->_document->offsetSet('containers', new ArrayObject());
        foreach ($containers as $key => $container) {
            if (!is_numeric($key)) {
                continue;
            }
            if (!empty($translation[$id][$container['name'] . '_Value'])) {
                $containers[$key]['value'] = $translation[$id][$container['name'] . '_Value'];
            }
            if (!empty($translation[$id][$container['name'] . '_Style'])) {
                $containers[$key]['style'] = $translation[$id][$container['name'] . '_Style'];
            }

            // Parse smarty tags
            $containers[$key]['value'] = $this->_preview && $this->_previewElementRenderer !== null
                ? ($this->_previewElementRenderer)((string) $container['name'], (string) $containers[$key]['value'])
                : StoredTemplates::fetch($this->_template, (string) $containers[$key]['value']);
            if ($container['name'] === 'Logo') {
                $containers[$key]['value'] = LogoText::apply((string) $containers[$key]['value'], Shopware()->Container()->get(LogoText::class)->forShop((int) $this->_subshop['id']));
            }

            $this->_document->offsetGet('containers')->offsetSet($container['name'], $containers[$key]);
        }
    }

    /**
     * Initiate smarty template engine
     *
     * @throws Exception
     */
    protected function initTemplateEngine()
    {
        $frontendThemeDirectory = Shopware()->Container()->get(PathResolver::class)->getFrontendThemeDirectory();

        $this->_template = clone Shopware()->Template();
        // Same as createData(); Smarty 4 declares a wrong return type for createData()
        $this->_view = new Smarty_Data(null, $this->_template);

        $path = basename($this->_subshop['doc_template']);

        if ($this->_template->security_policy) {
            $this->_template->security_policy->secure_dir[] = $frontendThemeDirectory . DIRECTORY_SEPARATOR . $path;
        }
        $this->_template->setTemplateDir(['custom' => $path]);
        $this->_template->setCompileId(str_replace('/', '_', $path) . '_' . $this->_subshop['id']);
    }

    /**
     * Sets the translation component
     *
     * @throws Exception
     */
    protected function setTranslationComponent()
    {
        $this->translationComponent = Shopware()->Container()->get(Shopware_Components_Translation::class);
    }

    /**
     * @throws Exception
     */
    protected function setOrder(Shopware_Models_Document_Order $order)
    {
        $this->_order = $order;

        $repository = Shopware()->Models()->getRepository(Shop::class);
        // "language" actually refers to a language-shop and not to a locale
        $shop = $repository->getById($this->_order->order->language);
        if ($shop === null) {
            throw new ModelNotFoundException(Shop::class, $this->_order->order->language);
        }

        if (!empty($this->_order->order->currencyID)) {
            $repository = Shopware()->Models()->getRepository(Currency::class);
            $currency = $repository->find($this->_order->order->currencyID);
            if ($currency === null) {
                throw new ModelNotFoundException(Currency::class, $this->_order->order->currencyID);
            }
            $shop->setCurrency($currency);
        }

        Shopware()->Container()->get(ShopRegistrationServiceInterface::class)->registerResources($shop);
    }

    /**
     * Set object configuration from array
     */
    protected function setConfig(array $config)
    {
        $this->_config = $config;
        foreach ($config as $key => $v) {
            if (property_exists($this, $key)) {
                $this->$key = $v;
            }
        }
    }

    /**
     * Save document in database / generate number
     *
     * @throws Exception
     * @throws RuntimeException
     * @throws Zend_Db_Adapter_Exception
     * @throws OptimisticLockException
     */
    protected function saveDocument()
    {
        if ($this->_preview == true) {
            return;
        }

        $typID = $this->_typID;

        $orderId = $this->_order->id;

        // nuevo5: accounting documents are never replaced, only delivery notes (Nuevo5\Components\Document\DocumentLock).
        // Of an invoice, several parts can be cancelled or credited.
        $typeKey = (string) ($this->_document['key'] ?? '');
        $unlimited = (bool) $this->_allowMultipleDocuments;
        try {
            $existingDocument = $unlimited || $this->correction?->chosen
                ? null
                : Shopware()->Container()->get(DocumentLock::class)->replaceable((int) $orderId, (int) $typID);
        } catch (DocumentLockedException $exception) {
            // Another cancellation or credit note is possible if something is left of the invoice
            throw DocumentCorrections::isCorrection($typeKey) && $exception->reason === DocumentLockedException::EXISTS
                ? new DocumentLockedException(DocumentLockedException::CORRECTED, $exception->numbers)
                : $exception;
        }

        $amountIsNet = (bool) ($this->_order->order->taxfree ? true : ($this->_config['netto'] ?? false));
        $amount = $amountIsNet ? Rounding::round($this->_order->amountNetto, 2) : Rounding::round($this->_order->amount, 2);

        // nuevo5: what the document says is stored with it
        $content = DocumentLock::isAccounting($typeKey) ? $this->_order->documentContent($amountIsNet) : null;
        if ($content !== null && DocumentCorrections::isCorrection($typeKey)) {
            $content = Shopware()->Container()->get(DocumentCorrections::class)->check((int) $orderId, $typeKey, $content, $this->correction, (int) round($amount * 100), $unlimited, $this->_order->isChangedByPlugin());
        }
        // A negative invoice could neither be cancelled nor booked
        if ($content !== null && $content->invoiceId === null && $amount < 0 && ($typeKey === 'invoice' || DocumentCorrections::isCorrection($typeKey))) {
            throw new CorrectionException(CorrectionException::NEGATIVE_AMOUNT);
        }
        if ($typID == DocumentLock::CANCELLATION_ID) {
            $amount *= -1;
        }

        $number = '';
        $needsNumber = true;
        if ($existingDocument !== null) {
            // Document already exist, and multiple documents are not allowed. Update date and amount!
            $rowID = $existingDocument['id'];
            $hash = $existingDocument['hash'];
            if ($hash === '' || $this->writesFile || Shopware()->Container()->get(DocumentLock::class)->sharesFile($rowID, $hash)) {
                // nuevo5: a file of its own. The previous one stays as it is until the new one is saved, and for good if
                // another document uses it.
                $this->replacedHash = $this->writesFile ? $hash : '';
                $hash = bin2hex(random_bytes(16));
            }
            Shopware()->Db()->query('UPDATE `s_order_documents` SET `date` = NOW(), `amount` = ?, `hash` = ? WHERE `id` = ?', [$amount, $hash, $rowID]);
            $number = $existingDocument['number'];
            // nuevo5: the creation of the document was aborted before it got a number
            $needsNumber = \in_array($number, ['', '0'], true);
            $this->replacesDocument = !$needsNumber;

            if (!empty($this->_config['attributes'])) {
                // Get the updated document
                $updatedDocument = Shopware()->Models()->getRepository(Document::class)->find($rowID);
                // Check its attributes
                if ($updatedDocument->getAttribute() === null) {
                    // Create a new attribute entity for the document
                    $updatedDocument->setAttribute(new DocumentAttribute());
                    // Persist the document
                    Shopware()->Models()->flush();
                }
                // Save all given attributes
                $documentAttributes = $updatedDocument->getAttribute();
                if (!$documentAttributes instanceof DocumentAttribute) {
                    throw new RuntimeException('Document attributes are not set correctly');
                }
                $documentAttributes->fromArray($this->_config['attributes']);
                // Persist the attributes
                Shopware()->Models()->flush();
            }
        } else {
            // Create new document

            $hash = bin2hex(random_bytes(16));

            $sql = '
            INSERT INTO s_order_documents (`date`, `type`, `userID`, `orderID`, `amount`, `docID`,`hash`)
            VALUES ( NOW() , ? , ? , ?, ?, ?,?)
            ';
            Shopware()->Db()->query($sql, [
                $typID,
                $this->_order->userID,
                $this->_order->id,
                $amount,
                '',
                $hash,
            ]);
            $rowID = Shopware()->Db()->lastInsertId();

            // Add an entry in s_order_documents_attributes for the created document
            // containing all values found in the 'attributes' element of '_config'
            $createdDocument = Shopware()->Models()->getRepository(Document::class)->findOneById($rowID);
            // Create a new attribute entity for the document
            $documentAttributes = new DocumentAttribute();
            $createdDocument->setAttribute($documentAttributes);
            if (!empty($this->_config['attributes'])) {
                if (!$createdDocument->getAttribute() instanceof DocumentAttribute) {
                    throw new RuntimeException('Document attributes are not set correctly');
                }
                // Save all given attributes
                $createdDocument->getAttribute()->fromArray($this->_config['attributes']);
            }
            // Persist the document
            Shopware()->Models()->flush();
        }

        if ($needsNumber) {
            // Get the next number and save it in the document. nuevo5: cancellations have a number of their own as well,
            // the cancelled invoice stays in "bid"
            $number = Shopware()->Container()->get(NumberRangeIncrementerInterface::class)->increment(
                DocumentLock::numberRange((int) $typID, (string) $this->_document['numbers'])
            );

            Shopware()->Db()->query('
                UPDATE `s_order_documents` SET `docID` = ? WHERE `id` = ? LIMIT 1 ;
            ', [$number, $rowID]);
        }

        if ($content !== null) {
            Shopware()->Container()->get(DocumentPositions::class)->save((int) $rowID, $content, $existingDocument !== null);
        }

        // nuevo5: tells plugins about the change (plugin SDK)
        Shopware()->Container()->get(ChangeReports::class)->updated(ChangedEntity::Order, [$orderId], 'documents');
        $this->_documentID = $number;
        $this->_documentRowID = (int) $rowID;
        $this->_documentHash = $hash;
    }

    /**
     * Creates the document with its number, its PDF and its e-invoice, or nothing of all this if one of the steps fails:
     * a number that was given to no document would be a gap, and a document without its file could not be created again.
     *
     * @throws Throwable
     */
    private function renderFile(): void
    {
        $container = Shopware()->Container();
        $connection = $container->get(Connection::class);
        $orderId = (int) $this->_order->id;

        $container->get(DocumentLock::class)->exclusive($orderId, function () use ($container, $connection, $orderId): void {
            $filesystem = $container->get('shopware.filesystem.private');
            $lock = $container->get(DocumentLock::class);
            if ($connection->fetchOne('SELECT 1 FROM s_order WHERE id = ?', [$orderId]) === false) {
                // Deleted while this request was waiting for the lock
                throw new RuntimeException('Die Bestellung gibt es nicht mehr. Es wurde kein Beleg erstellt.');
            }
            // Read before the transaction, see below
            $numberRange = $lock->numberRangeOf((int) $this->_typID);
            $this->writesFile = true;
            $this->replacedHash = '';
            // Set if a plugin called renderHtml() before, which has saved the document already
            $savedHash = $this->_documentHash;
            $connection->beginTransaction();
            try {
                // Before anything is read: with innodb_snapshot_isolation (MariaDB), waiting for the number later on
                // fails with error 1020 if another document has taken one since the first read of the transaction
                $lock->lockNumberRange($numberRange);
                $pdf = $this->renderPdf($this->renderHtml());
                if ($this->_documentHash) {
                    $filesystem->write(DocumentLock::pdf($this->_documentHash), $pdf);

                    // nuevo5: e-invoice (EN 16931) next to the PDF for invoices and credit notes, if enabled (Roadmap R3)
                    $container->get(EInvoiceService::class)->createForDocument($this);

                    // After the e-invoice, which may have been embedded into the PDF
                    $container->get(DocumentLog::class)->created(
                        (int) $this->_documentRowID,
                        $this->_documentHash,
                        $this->replacesDocument,
                        $this->refersToInvoice() ? (string) $this->_documentBid : '',
                        \is_string($this->_config['date'] ?? null) ? $this->_config['date'] : ''
                    );
                }
                $connection->commit();
            } catch (Throwable $exception) {
                try {
                    $connection->rollBack();
                } catch (Throwable) {
                    // The server has rolled back on its own (deadlock, error 1020); the caller gets the first error
                }
                if ($this->_documentHash && $this->_documentHash !== $savedHash) {
                    foreach ([DocumentLock::pdf($this->_documentHash), EInvoiceService::path($this->_documentHash)] as $file) {
                        if ($filesystem->fileExists($file)) {
                            $filesystem->delete($file);
                        }
                    }
                }
                $this->_documentID = null;
                $this->_documentRowID = null;
                $this->_documentHash = null;

                throw $exception;
            } finally {
                $this->writesFile = false;
            }

            $this->deleteReplacedFile($lock);
            if (!$this->_documentHash) {
                $this->outputPdf($pdf);
            }
        });
    }

    private function deleteReplacedFile(DocumentLock $lock): void
    {
        try {
            $lock->deleteFile($this->replacedHash);
        } catch (Throwable $exception) {
            // The new document is saved; a file left over must not look like a failure
            Shopware()->Container()->get('corelogger')->warning('The file of the replaced document could not be deleted: ' . $exception->getMessage(), ['exception' => $exception]);
        }
    }

    private function outputPdf(string $pdf): never
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="document.pdf"');
        echo $pdf;
        exit;
    }

    private function refersToInvoice(): bool
    {
        return DocumentCorrections::isCorrection($this->_document['key'] ?? '');
    }

    /**
     * Number of the newest invoice of the order, null without one.
     */
    private function newestInvoice(int $orderId): ?string
    {
        $number = Shopware()->Container()->get(Connection::class)->fetchOne(
            "SELECT doc.docID FROM s_order_documents doc INNER JOIN s_core_documents t ON t.id = doc.type AND t.`key` = 'invoice'
             WHERE doc.orderID = ? AND doc.docID NOT IN ('', '0') ORDER BY doc.date DESC, doc.id DESC LIMIT 1",
            [$orderId]
        );

        return $number === false ? null : (string) $number;
    }

    private function isSample(): bool
    {
        return $this->_preview && !empty($this->_config['_previewSample']);
    }

    /**
     * Shop of a preview with sample data, as for an order of this shop.
     *
     * @return array<string, mixed>
     */
    private function previewShop(int $shopId): array
    {
        return Shopware()->Db()->fetchRow(
            "SELECT
                 s.id,
                 m.document_template_id as doc_template_id,
                 m.template_id as template_id,
                 (SELECT CONCAT('templates/', template) FROM s_core_templates WHERE id = m.document_template_id) as doc_template,
                 (SELECT CONCAT('templates/', template) FROM s_core_templates WHERE id = m.template_id) as template,
                 s.id as isocode,
                 s.locale_id as locale
             FROM s_core_shops s
             INNER JOIN s_core_shops m ON m.id = COALESCE(s.main_id, s.id)
             WHERE s.id = ?",
            [$shopId]
        ) ?: throw new Enlight_Exception(sprintf('Unknown shop "%d"', $shopId));
    }
}
