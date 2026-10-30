<?php
/**
 * SMCstylus_ProductFeed – Feed download.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Controller\Get;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpHeadActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use SMCstylus\ProductFeed\Model\Download\Server;

class Index implements HttpGetActionInterface, HttpHeadActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ResponseInterface $response,
        private readonly Server $server
    ) {
    }

    public function execute(): ResponseInterface
    {
        $r = $this->server->resolve(
            (string)$this->request->getParam('token'),
            (string)$this->request->getParam('file'),
            [
                'If-None-Match' => (string)$this->request->getHeader('If-None-Match'),
                'If-Modified-Since' => (string)$this->request->getHeader('If-Modified-Since'),
            ],
            (string)$this->request->getHeader('User-Agent')
        );
        // no layout and no public/max-age header: the built-in FPC and Varnish only store pages that ask for it
        $this->response->setHttpResponseCode($r['status']);
        foreach ($r['headers'] as $name => $value) {
            $this->response->setHeader($name, $value, true);
        }
        if ($r['status'] === 404) {
            $this->response->setHeader('Content-Type', 'text/plain; charset=UTF-8', true)->setBody('Not found');
            return $this->response;
        }
        $fh = $r['handle'];
        if ($fh === null || $this->request->getMethod() === 'HEAD') {
            if ($fh !== null) {
                fclose($fh);
            }
            return $this->response;
        }
        // stream in chunks: feeds are big, nothing is held in memory
        $this->response->sendHeaders();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        while (!feof($fh)) {
            echo fread($fh, 65536);
            flush();
        }
        fclose($fh);
        return $this->response;
    }
}
