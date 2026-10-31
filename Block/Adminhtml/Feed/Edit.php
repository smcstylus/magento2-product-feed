<?php
/**
 * SMCstylus_ProductFeed – Feed editor block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Block\Adminhtml\Feed;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Form\Renderer\Fieldset;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Rule\Block\Conditions;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductFeed\Model\Channel\Registry;
use SMCstylus\ProductFeed\Model\Compressor;
use SMCstylus\ProductFeed\Model\Editor\FormSaver;
use SMCstylus\ProductFeed\Model\Editor\FormState;
use SMCstylus\ProductFeed\Model\Editor\SourceCatalog;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedRepository;
use SMCstylus\ProductFeed\Model\Rule\Condition\Combine;
use SMCstylus\ProductFeed\Model\Rule\RuleFactory;
use SMCstylus\ProductFeed\Model\Safety\ChannelRules;

/** The tabbed editor of one feed. The form shows the feed, or what was typed when a save was refused. */
class Edit extends Template
{
    public const RULE_FIELDSET = 'smcpf_conditions_fieldset';

    private ?Feed $feed = null;
    private ?array $restored = null;

    public function __construct(
        Context $context,
        private readonly \Magento\Backend\Model\Session $session,
        private readonly FeedRepository $feeds,
        private readonly Registry $channels,
        private readonly ChannelRules $channelRules,
        private readonly SourceCatalog $sources,
        private readonly StoreManagerInterface $storeManager,
        private readonly CategoryCollectionFactory $categories,
        private readonly ResourceConnection $resource,
        private readonly AuthorizationInterface $authorization,
        private readonly TimezoneInterface $timezone,
        private readonly FormFactory $formFactory,
        private readonly RuleFactory $ruleFactory,
        private readonly Conditions $conditionsRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function feed(): Feed
    {
        return $this->feed ??= $this->feeds->get((int)$this->getRequest()->getParam('id'));
    }

    public function allowed(string $what): bool
    {
        return $this->authorization->isAllowed('SMCstylus_ProductFeed::' . $what);
    }

    /** What a refused save left in the session (read once): the posted values and the messages. */
    public function restored(): array
    {
        if ($this->restored === null) {
            $r = (array)($this->session->getSmcpfEditor(true) ?: []);
            $this->restored = (int)($r['id'] ?? 0) === (int)$this->feed()->getId() ? $r : [];
        }
        return $this->restored;
    }

    public function errors(): array
    {
        return (array)($this->restored()['errors'] ?? []);
    }

    public function url(string $action, array $params = []): string
    {
        return $this->getUrl('smcproductfeed/feed/' . $action, $params + ['id' => $this->feed()->getId()]);
    }

    public function activeTab(): string
    {
        $tab = (string)$this->getRequest()->getParam('tab', 'general');
        return in_array($tab, FormSaver::TABS, true) ? $tab : 'general';
    }

    /** @return array<string, string> tab id => label, in order (Amasty's names, then the two new ones) */
    public function tabs(): array
    {
        return ['general' => (string)__('General'), 'content' => (string)__('Content'), 'format' => (string)__('Format'),
            'conditions' => (string)__('Conditions'), 'schedule' => (string)__('Schedule'), 'analytics' => (string)__('Analytics'),
            'ftp' => (string)__('FTP Settings'), 'safety' => (string)__('Safety'), 'activity' => (string)__('Activity')];
    }

    /** Which tab each refused field belongs to, for the red counters on the tab buttons. */
    public function tabOf(string $key): string
    {
        return match (true) {
            in_array($key, ['fields', 'delimiter', 'enclosure', 'item_tag', 'xml_header'], true) => 'content',
            str_starts_with($key, 'format.') => 'format',
            $key === 'conditions' => 'conditions',
            $key === 'schedule' => 'schedule',
            str_starts_with($key, 'utm.') => 'analytics',
            str_starts_with($key, 'delivery.') => 'ftp',
            str_starts_with($key, 'safety.') => 'safety',
            default => 'general',
        };
    }

    /** The values the form shows, in the shape of the post (`feed[...]`). */
    public function state(): array
    {
        $post = (array)($this->restored()['post']['feed'] ?? []);
        if ($post) {
            $fields = json_decode((string)($post['fields_json'] ?? ''), true);
            $post['fields'] = is_array($fields) ? $fields : $this->storedFields();
            $post['delivery'] = (array)($post['delivery'] ?? []) + ['password' => ''];
            return $post;
        }
        return FormState::fromFeed($this->feed());
    }

    private function storedFields(): array
    {
        return array_values(array_map(static fn($d) => $d->toArray(), $this->feed()->getFields()));
    }

    public function hasPassword(): bool
    {
        return (string)($this->feed()->getSettings('delivery')['password'] ?? '') !== '';
    }

    public function hostKey(): string
    {
        return (string)($this->feed()->getSettings('delivery')['host_key'] ?? '');
    }

    /** @return array<string, string> */
    public function channelOptions(): array
    {
        $out = ['custom' => (string)__('Custom')];
        foreach ($this->channels->all() as $code => $c) {
            $out[$code] = $c['label'];
        }
        return $out;
    }

    /** @return array<int, string> store id => label */
    public function storeOptions(): array
    {
        $out = [];
        foreach ($this->storeManager->getStores() as $s) {
            $out[(int)$s->getId()] = $s->getWebsite()->getName() . ' / ' . $s->getName();
        }
        return $out;
    }

    /** @return array<int, string> category id => name indented by depth */
    public function categoryOptions(): array
    {
        $items = $this->categories->create()->addAttributeToSelect('name')->addFieldToFilter('level', ['gt' => 1])->getItems();
        uasort($items, static fn($a, $b) => array_map('intval', explode('/', (string)$a->getPath())) <=> array_map('intval', explode('/', (string)$b->getPath())));
        $out = [];
        foreach ($items as $c) {
            $out[(int)$c->getId()] = str_repeat("\u{00A0}\u{00A0}", max(0, (int)$c->getLevel() - 2)) . $c->getName();
        }
        return $out;
    }

    public function compressOptions(): array
    {
        return array_combine(Compressor::MODES, [(string)__('None'), 'ZIP', 'GZ (gzip)', 'BZ2 (bzip2)']);
    }

    /** Magento's rule widget with this module's Combine, filled from the feed or from the refused post. */
    public function conditionsHtml(): string
    {
        $rule = $this->ruleFactory->create();
        $posted = FormSaver::postedTree((array)($this->restored()['post'] ?? [])) ?? [];
        if ($posted && !isset($this->errors()['conditions'])) {
            try {
                $rule->loadPost(['conditions' => $posted]);
            } catch (\Magento\Framework\Exception\LocalizedException $e) {
                $rule = $this->ruleFactory->create(); // a refused tree is not shown again
            }
        } elseif (is_array($tree = $this->feed()->getSettings('conditions')['rules'] ?? null) && $tree) {
            $rule->loadTree($tree);
        }
        $conditions = $rule->getConditions();
        $this->tag($conditions);
        $form = $this->formFactory->create();
        $form->setUseContainer(false);
        $renderer = $this->getLayout()->createBlock(Fieldset::class);
        $renderer->setTemplate('SMCstylus_ProductFeed::feed/rule-fieldset.phtml')
            ->setNewChildUrl($this->getUrl('smcproductfeed/feed/newConditionHtml', ['form' => self::RULE_FIELDSET]))
            ->setFieldSetId(self::RULE_FIELDSET);
        $fieldset = $form->addFieldset('smcpf_rule', ['legend' => (string)__('Product rules')])->setRenderer($renderer);
        $fieldset->addField('conditions', 'text', ['name' => 'conditions', 'label' => (string)__('Conditions'), 'title' => (string)__('Conditions')])
            ->setRule($rule)->setRenderer($this->conditionsRenderer);
        return $form->toHtml();
    }

    private function tag(\Magento\Rule\Model\Condition\AbstractCondition $c): void
    {
        $c->setJsFormObject(self::RULE_FIELDSET);
        foreach ((array)$c->getConditions() as $child) {
            $this->tag($child);
        }
    }

    /** @return array<string, mixed> everything editor.js needs */
    public function jsConfig(): array
    {
        $f = $this->feed();
        return [
            'fields' => $this->state()['fields'],
            'sources' => $this->sources->all(),
            'required' => $this->channelRules->required($f->getChannel()),
            'requiredByChannel' => ['custom' => [], 'google' => $this->channelRules->required('google'), 'meta' => $this->channelRules->required('meta')],
            'previewUrl' => $this->url('fieldPreview'),
            'testUrl' => $this->url('testConnection'),
            'textUrl' => $this->url('fieldText'),
            'textMode' => ($this->state()['fields_mode'] ?? '') === 'text',
            'formKey' => $this->getFormKey(),
            'errors' => $this->errors(),
            'tab' => $this->activeTab(),
            'tabOfError' => array_map(fn($k) => $this->tabOf((string)$k), array_keys($this->errors())),
            'canEdit' => $this->allowed('edit'),
            'text' => [
                'noPreview' => (string)__('No example yet.'), 'loading' => (string)__('Loading the example...'),
                'testing' => (string)__('Testing...'), 'testFailed' => (string)__('The test could not be run. Try again.'),
                'remove' => (string)__('Remove this field?'), 'empty' => (string)__('empty'), 'required' => (string)__('required'),
                'requiredEmpty' => (string)__('required, empty here'), 'noMatch' => (string)__('No match. Press Enter to use the text as an attribute code.'),
                'leave' => (string)__('You have unsaved changes.'),
                'tField' => (string)__('Field'), 'tStatic' => (string)__('Fixed text'), 'tGroup' => (string)__('Group'), 'tRepeat' => (string)__('Repeated'),
                'tRaw' => (string)__('Raw XML'), 'kAttribute' => (string)__('Attribute'), 'kComputed' => (string)__('Computed'), 'kCalculated' => (string)__('Calculated'),
                'pNo' => (string)__('Own value'), 'pYes' => (string)__('From parent'), 'pIf' => (string)__('Parent if empty'),
                'modifier' => (string)__('Modifier'), 'argument' => (string)__('Argument'), 'arg' => (string)__('arg'),
                'removeModifier' => (string)__('Remove modifier'), 'addModifier' => (string)__('+ modifier'),
                'subfields' => (string)__('%1 sub-field(s), open More to edit'), 'sourceKind' => (string)__('Source kind'), 'source' => (string)__('Source'),
                'searchPh' => (string)__('Search attributes, computed values...'), 'fromParent' => (string)__('Value from parent'),
                'parentProduct' => (string)__('Parent product'), 'before' => (string)__('Text before'), 'after' => (string)__('Text after'),
                'cdata' => (string)__('Wrap in CDATA'), 'optional' => (string)__('Leave the tag out when empty'),
                'repeatFrom' => (string)__('Repeat from'), 'atMost' => (string)__('At most'), 'galleryImages' => (string)__('Gallery images'),
                'commaList' => (string)__('Comma separated list'), 'addSub' => (string)__('Add sub-field'),
                'galleryNote' => (string)__('The gallery images of the product, from the first up to the maximum. No source needed.'),
                'tagName' => (string)__('Tag or column name'), 'drag' => (string)__('Drag to reorder'), 'up' => (string)__('Move up'),
                'down' => (string)__('Move down'), 'removeField' => (string)__('Remove field'), 'more' => (string)__('More'),
                'textFailed' => (string)__('The text could not be converted. Try again.'), 'viewText' => (string)__('Text'), 'viewTable' => (string)__('Table'),
                'copied' => (string)__('Copied'), 'copy' => (string)__('Copy'), 'fieldType' => (string)__('Field type'),
            ],
        ];
    }

    /** @return array{runs: array[], downloads: array[]} the last runs and downloads, times in the admin time zone */
    public function activity(): array
    {
        $db = $this->resource->getConnection();
        $id = (int)$this->feed()->getId();
        $when = fn($utc) => $utc ? $this->timezone->formatDateTime(new \DateTime((string)$utc, new \DateTimeZone('UTC')), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM) : '';
        $runs = [];
        foreach ($db->fetchAll('SELECT * FROM ' . $this->resource->getTableName('smcstylus_product_feed_run') . ' WHERE feed_id = ? ORDER BY run_id DESC LIMIT 20', [$id]) as $r) {
            $secs = $r['finished_at'] ? max(0, strtotime($r['finished_at'] . ' UTC') - strtotime($r['started_at'] . ' UTC')) : null;
            $runs[] = ['at' => $when($r['started_at']), 'seconds' => $secs, 'status' => (string)$r['status'], 'products' => (int)$r['products'],
                'skipped' => (int)$r['skipped'], 'published' => (bool)$r['published'], 'message' => (string)$r['message'],
                'reasons' => (array)(json_decode((string)$r['skipped_reasons'], true) ?: [])];
        }
        $downloads = [];
        foreach ($db->fetchAll('SELECT * FROM ' . $this->resource->getTableName('smcstylus_product_feed_download') . ' WHERE feed_id = ? ORDER BY download_id DESC LIMIT 30', [$id]) as $r) {
            $downloads[] = ['at' => $when($r['at']), 'class' => (string)$r['agent_class'], 'agent' => (string)$r['user_agent'], 'status' => (int)$r['http_status']];
        }
        return ['runs' => $runs, 'downloads' => $downloads];
    }

    /** True when the last run was refused by the safety checks and "Publish anyway" has something to publish. */
    public function canPublishAnyway(): bool
    {
        $last = $this->activity()['runs'][0] ?? null;
        return $this->allowed('manage') && $last !== null && $last['status'] === 'blocked';
    }

    public function publicUrl(): string
    {
        return $this->feeds->servedName($this->feed()) !== null ? $this->feeds->publicUrl($this->feed()) : '';
    }

    public function timezoneLabel(): string
    {
        return (string)$this->timezone->getConfigTimezone('store', $this->feed()->getStoreId());
    }

    public function combineClass(): string
    {
        return Combine::class;
    }
}
