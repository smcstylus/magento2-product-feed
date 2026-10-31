<?php
/**
 * SMCstylus_ProductFeed – Converts the Content tab between table and text view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Adminhtml\Feed;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Editor\TemplateText;
use SMCstylus\ProductFeed\Model\Field\Definition;
use SMCstylus\ProductFeed\Model\Field\Schema;

class FieldText extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductFeed::edit';

    public function __construct(
        Context $context,
        private readonly TemplateText $text,
        private readonly JsonFactory $json,
        private readonly LoggerManager $loggerManager
    ) {
        parent::__construct($context);
    }

    /** direction=text: fields_json to text. direction=fields: text to fields. Nothing is saved. */
    public function execute()
    {
        $req = $this->getRequest();
        $format = $req->getPost('format') === 'xml' ? 'xml' : 'csv';
        try {
            if ($req->getPost('direction') === 'fields') {
                [$defs, $errors] = $this->text->parse((string)$req->getPost('text', ''), $format);
                $data = $errors ? ['errors' => $errors] : ['fields' => array_map(static fn(Definition $d) => $d->toArray(), $defs)];
            } else {
                $raw = json_decode((string)$req->getPost('fields_json', ''), true);
                $raw = is_array($raw) ? array_values(array_filter($raw, 'is_array')) : [];
                $problems = Schema::validate($raw);
                $data = $problems ? ['errors' => $problems]
                    : ['text' => $this->text->serialize(array_map([Definition::class, 'fromArray'], $raw), $format)];
            }
        } catch (\Throwable $e) {
            $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Field text conversion failed: ' . $e->getMessage());
            $data = ['errors' => [(string)__('The text could not be converted. See the log for details.')]];
        }
        return $this->json->create()->setData($data);
    }
}
