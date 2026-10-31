<?php
/**
 * SMCstylus_ProductFeed – Download decision.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Download;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductFeed\Model\Config;
use SMCstylus\ProductFeed\Model\Feed;
use SMCstylus\ProductFeed\Model\FeedRepository;

/** Decides status and headers of a feed download and logs it; the controller only streams the result. */
class Server
{
    private const TYPES = ['xml' => 'application/xml; charset=UTF-8', 'csv' => 'text/csv; charset=UTF-8',
        'gz' => 'application/gzip', 'zip' => 'application/zip', 'bz2' => 'application/x-bzip2'];

    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly Logger $logger,
        private readonly AgentClassifier $classifier,
        private readonly DirectoryList $directories,
        private readonly LoggerManager $loggerManager,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param array<string,string> $request request headers (If-None-Match, If-Modified-Since)
     * @return array{status:int,headers:array<string,string>,path:?string,handle:?resource} handle is open and set only when a 200 is to be sent; the caller closes it
     */
    public function resolve(string $token, string $name, array $request, string $userAgent): array
    {
        $none = ['status' => 404, 'headers' => ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'], 'path' => null, 'handle' => null];
        $feed = preg_match('/^[0-9a-f]{32}$/', $token) ? $this->feeds->getByToken($token) : null;
        if ($feed === null) {
            return $none;
        }
        $result = $none;
        $served = $feed->getIsActive() && $this->storeServable($feed) ? $this->feeds->servedName($feed) : null;
        $path = $served !== null && $served === $name ? $this->directories->getPath(DirectoryList::VAR_DIR) . '/smcstylus/product-feed/public/' . $served : null;
        // open first and take the size from the same handle: a republish between stat and read cannot skew Content-Length
        $fh = $path !== null && is_file($path) ? @fopen($path, 'rb') : false;
        if ($fh) {
            $result = $this->ok($feed, $served, $path, $request, $fh);
        }
        try {
            $this->logger->log((int)$feed->getId(), $this->classifier->classify($userAgent), $userAgent, $result['status']);
        } catch (\Throwable $e) {
            try {
                $this->loggerManager->getForModule('SMCstylus_ProductFeed')->error('Download not logged: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
            }
        }
        return $result;
    }

    private function ok(Feed $feed, string $served, string $path, array $request, $fh): array
    {
        $st = fstat($fh);
        $size = (int)$st['size'];
        $mtime = (int)$st['mtime'];
        $etag = '"' . sha1((string)$feed->getPublishedAt() . $size) . '"';
        $headers = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'ETag' => $etag,
            'Last-Modified' => gmdate('D, d M Y H:i:s', $mtime) . ' GMT'];
        $inm = $request['If-None-Match'] ?? '';
        $ims = isset($request['If-Modified-Since']) ? strtotime($request['If-Modified-Since']) : false;
        // If-None-Match wins over If-Modified-Since when both are sent
        $same = $inm !== ''
            ? in_array($etag, array_map(static fn($t) => preg_replace('#^W/#', '', trim($t)), explode(',', $inm)), true) || trim($inm) === '*'
            : ($ims !== false && $ims >= $mtime);
        if ($same) {
            fclose($fh);
            return ['status' => 304, 'headers' => $headers, 'path' => null, 'handle' => null];
        }
        $ext = strtolower(pathinfo($served, PATHINFO_EXTENSION));
        $headers['Content-Type'] = self::TYPES[$ext] ?? 'text/plain; charset=UTF-8';
        $headers['Content-Length'] = (string)$size;
        return ['status' => 200, 'headers' => $headers, 'path' => $path, 'handle' => $fh];
    }

    /** A feed of a disabled store view is served only while the setting allows it; a missing store counts as disabled. */
    private function storeServable(Feed $feed): bool
    {
        if ($this->config->isServeInactiveStores() || $feed->getStoreId() === 0) {
            return true;
        }
        try {
            return (bool)$this->storeManager->getStore($feed->getStoreId())->isActive();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
