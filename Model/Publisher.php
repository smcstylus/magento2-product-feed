<?php
/**
 * SMCstylus_ProductFeed – Publisher.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

use Magento\Framework\Exception\LocalizedException;

class Publisher
{
    public const FILENAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,200}$/';

    /** @throws LocalizedException */
    public static function assertFilename(string $name): void
    {
        if (!preg_match(self::FILENAME_PATTERN, $name) || $name !== basename($name) || str_contains($name, '..')) {
            throw new LocalizedException(__('Invalid file name: %1', $name));
        }
    }

    public function __construct(private readonly Compressor $compressor)
    {
    }

    /**
     * Moves the finished temp file over the public one with rename(), so a reader sees the old or the new file,
     * never half of one. The compressed variant is built first: if it fails, nothing is published.
     * The previous file (and its compressed variants) goes when the file name changed.
     *
     * @return string public path of the variant the download serves (the compressed one when configured)
     */
    public function publish(string $tmp, string $publicDir, string $filename, string $compress, ?string $previousFilename): string
    {
        self::assertFilename($filename);
        if (!is_dir($publicDir) && !mkdir($publicDir, 0775, true) && !is_dir($publicDir)) {
            throw new \RuntimeException('Cannot create ' . $publicDir);
        }
        $publicReal = realpath($publicDir);
        $packed = $compress === 'none' ? null : $this->compressor->compress($tmp, $compress, $filename);
        $served = $publicDir . '/' . $filename;
        try {
            // compressed variant first: a failure here leaves the plain public file as it was
            if ($packed !== null) {
                $served = $this->move($packed, $served . Compressor::extension($compress), $publicReal);
            }
            $this->move($tmp, $publicDir . '/' . $filename, $publicReal);
        } finally {
            if ($packed !== null && is_file($packed)) {
                unlink($packed);
            }
        }
        if ($previousFilename !== null && $previousFilename !== $filename && preg_match(self::FILENAME_PATTERN, $previousFilename)
            && $previousFilename === basename($previousFilename) && !str_contains($previousFilename, '..')) {
            foreach (['', '.zip', '.gz', '.bz2'] as $ext) {
                @unlink($publicDir . '/' . basename($previousFilename) . $ext);
            }
        }
        foreach (array_diff(Compressor::MODES, ['none', $compress]) as $m) {
            @unlink($publicDir . '/' . $filename . Compressor::extension($m));
        }
        return $served;
    }

    /** Removes a feed's public file and every compressed variant of it. */
    public function remove(string $publicDir, string $filename): void
    {
        if (!preg_match(self::FILENAME_PATTERN, $filename) || $filename !== basename($filename) || str_contains($filename, '..')) {
            return;
        }
        foreach (['', '.zip', '.gz', '.bz2'] as $ext) {
            @unlink($publicDir . '/' . $filename . $ext);
        }
    }

    private function move(string $from, string $to, string|false $publicReal): string
    {
        if ($publicReal === false || realpath(dirname($to)) !== $publicReal) {
            throw new \RuntimeException('Refusing to publish outside the public directory: ' . $to);
        }
        if (!rename($from, $to)) {
            throw new \RuntimeException('Cannot publish ' . $to);
        }
        return $to;
    }
}
