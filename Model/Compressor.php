<?php
/**
 * SMCstylus_ProductFeed – Compressor.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model;

class Compressor
{
    public const MODES = ['none', 'zip', 'gz', 'bz2'];

    /** Extension of the compressed variant, empty for none. */
    public static function extension(string $mode): string
    {
        return in_array($mode, ['zip', 'gz', 'bz2'], true) ? '.' . $mode : '';
    }

    /**
     * Writes "<source><ext>" next to the source and returns its path.
     *
     * @param string $entryName name of the file inside a zip
     */
    public function compress(string $source, string $mode, string $entryName): string
    {
        $target = $source . self::extension($mode);
        if ($mode === 'gz') {
            $this->stream('compress.zlib://' . $target, $source, 'wb6');
        } elseif ($mode === 'bz2') {
            if (!function_exists('bzopen')) {
                throw new \RuntimeException('bz2 compression is not available on this server (PHP bz2 extension missing).');
            }
            $this->stream('compress.bzip2://' . $target, $source, 'wb');
        } elseif ($mode === 'zip') {
            $zip = new \ZipArchive();
            if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true || !$zip->addFile($source, basename($entryName)) || !$zip->close()) {
                throw new \RuntimeException('Cannot create ' . $target);
            }
        }
        return $target;
    }

    private function stream(string $uri, string $source, string $mode): void
    {
        $in = fopen($source, 'rb');
        $out = $in ? fopen($uri, $mode) : false;
        if (!$in || !$out) {
            throw new \RuntimeException('Cannot compress ' . $source);
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
    }
}
