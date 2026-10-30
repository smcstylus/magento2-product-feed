<?php
/**
 * SMCstylus_ProductFeed – FTP / SFTP upload.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-feed
 */
declare(strict_types=1);

namespace SMCstylus\ProductFeed\Model\Delivery;

use Magento\Framework\Encryption\EncryptorInterface;
use SMCstylus\ProductFeed\Model\Feed;

/** Sends the published file to the feed's FTP or SFTP target (settings "delivery"); the password is stored encrypted. */
class Uploader
{
    public function __construct(private readonly EncryptorInterface $encryptor)
    {
    }

    public function isEnabled(Feed $feed): bool
    {
        return in_array($feed->getSettings('delivery')['type'] ?? 'none', ['ftp', 'ftps', 'sftp'], true);
    }

    /**
     * @return string what was done, for the run message
     * @throws \RuntimeException when the upload cannot be done
     */
    public function upload(Feed $feed, string $localFile): string
    {
        $d = $feed->getSettings('delivery');
        $type = (string)($d['type'] ?? '');
        $name = basename($localFile);
        $dir = rtrim((string)($d['path'] ?? ''), '/');
        $remote = ($dir === '' ? '' : $dir . '/') . $name;
        $password = $this->encryptor->decrypt((string)($d['password'] ?? ''));
        $host = (string)($d['host'] ?? '');
        if ($host === '') {
            throw new \RuntimeException('No upload host set.');
        }
        $note = '';
        if ($type === 'ftp' || $type === 'ftps') {
            $this->ftp($d, $host, $password, $localFile, $remote, $type === 'ftps');
            $note = $type === 'ftp' ? ' (plain FTP, unencrypted)' : '';
        } elseif ($type === 'sftp') {
            $this->sftp($feed, $d, $host, $password, $localFile, $remote);
        } else {
            throw new \RuntimeException('Unknown delivery type: ' . $type);
        }
        return strtoupper($type) . ' uploaded ' . $name . ' to ' . $host . $note;
    }

    /**
     * Connect and log in, nothing more: no file is sent and no setting is stored (not even a first host key).
     *
     * @return string what worked, for the admin
     * @throws \RuntimeException with the reason in plain words
     */
    public function test(Feed $feed): string
    {
        $d = $feed->getSettings('delivery');
        $type = (string)($d['type'] ?? '');
        $host = trim((string)($d['host'] ?? ''));
        if ($host === '' || !in_array($type, ['ftp', 'ftps', 'sftp'], true)) {
            throw new \RuntimeException('Choose FTP, FTPS or SFTP and enter the server first.');
        }
        $password = $this->encryptor->decrypt((string)($d['password'] ?? ''));
        $dir = trim((string)($d['path'] ?? ''), '/');
        if ($type === 'sftp') {
            return $this->testSftp($d, $host, $password);
        }
        $port = (int)($d['port'] ?? 21) ?: 21;
        if ($type === 'ftps') {
            $error = $this->curlClient()->run([
                CURLOPT_URL => 'ftp://' . $host . ':' . $port . '/' . ($dir === '' ? '' : implode('/', array_map('rawurlencode', explode('/', $dir))) . '/'),
                CURLOPT_PROTOCOLS => CURLPROTO_FTP | CURLPROTO_FTPS, CURLOPT_USERPWD => (string)($d['user'] ?? '') . ':' . $password,
                CURLOPT_DIRLISTONLY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_USE_SSL => CURLUSESSL_ALL,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20,
            ] + (($d['ca_path'] ?? '') !== '' ? [CURLOPT_CAINFO => (string)$d['ca_path']] : []));
            if ($error !== null) {
                throw new \RuntimeException('FTPS: ' . $error . '.');
            }
            return 'FTPS: connected to ' . $host . ':' . $port . ', logged in' . ($dir === '' ? '' : ', folder /' . $dir . ' found') . '.';
        }
        if (!function_exists('ftp_connect')) {
            throw new \RuntimeException('FTP not available (PHP ftp extension missing).');
        }
        $c = @ftp_connect($host, $port, 10);
        if (!$c) {
            // ftp_connect gives no reason; a plain socket attempt does (refused, timed out, unknown host)
            $socket = @stream_socket_client('tcp://' . $host . ':' . $port, $no, $reason, 5);
            $socket && fclose($socket);
            throw new \RuntimeException('Cannot connect to ' . $host . ':' . $port . ' ('
                . ($socket ? 'the port answers but it is not an FTP server' : (trim((string)$reason) ?: 'no answer')) . ').');
        }
        try {
            @ftp_set_option($c, FTP_TIMEOUT_SEC, 10);
            if (!@ftp_login($c, (string)($d['user'] ?? ''), $password)) {
                throw new \RuntimeException('Connected to ' . $host . ':' . $port . ' but the login was refused. Check user and password.');
            }
            if ($dir !== '' && !@ftp_chdir($c, '/' . $dir)) {
                throw new \RuntimeException('Logged in, but the folder /' . $dir . ' does not exist on the server.');
            }
        } finally {
            ftp_close($c);
        }
        return 'FTP: connected to ' . $host . ':' . $port . ', logged in' . ($dir === '' ? '' : ', folder /' . $dir . ' found') . ' (plain FTP, unencrypted).';
    }

    private function testSftp(array $d, string $host, string $password): string
    {
        $port = (int)($d['port'] ?? 22) ?: 22;
        try {
            $c = $this->sftpClient($host, $port, 10);
            $blob = explode(' ', (string)$c->getServerPublicHostKey())[1] ?? '';
        } catch (\Throwable $e) {
            throw new \RuntimeException('SFTP: ' . rtrim($e->getMessage(), '.') . '.');
        }
        if ($blob === '' || ($raw = base64_decode($blob, true)) === false) {
            throw new \RuntimeException('Cannot connect to ' . $host . ':' . $port . ' (no SSH host key received).');
        }
        $print = 'SHA256:' . rtrim(base64_encode(hash('sha256', $raw, true)), '=');
        $known = trim((string)($d['host_key'] ?? ''));
        if ($known !== '' && !hash_equals($known, $print)) {
            throw new \RuntimeException('SFTP host key changed (expected ' . $known . ', got ' . $print . '). If the server was replaced on purpose, use Clear host key.');
        }
        if (!$c->login((string)($d['user'] ?? ''), $password)) {
            throw new \RuntimeException('Connected to ' . $host . ':' . $port . ' but the login was refused. Check user and password.');
        }
        return 'SFTP: connected to ' . $host . ':' . $port . ', logged in. ' . ($known !== '' ? 'Host key matches the pinned one (' . $print . ').'
            : 'First contact, host key ' . $print . ' will be pinned on the first upload.');
    }

    private function ftp(array $d, string $host, string $password, string $local, string $remote, bool $tls): void
    {
        if ($tls) {
            $this->ftps($d, $host, $password, $local, $remote);
            return;
        }
        if (!function_exists('ftp_connect')) {
            throw new \RuntimeException('FTP not available (PHP ftp extension missing).');
        }
        $port = (int)($d['port'] ?? 21) ?: 21;
        $c = @ftp_connect($host, $port, 30);
        if (!$c) {
            throw new \RuntimeException('Cannot connect to ' . $host);
        }
        try {
            if (!@ftp_login($c, (string)($d['user'] ?? ''), $password)) {
                throw new \RuntimeException('FTP login refused.');
            }
            ftp_pasv($c, ($d['passive'] ?? true) !== false);
            // upload under a temporary name, then rename: the remote reader never sees half a file
            if (!@ftp_put($c, $remote . '.part', $local, FTP_BINARY)
                || !(@ftp_rename($c, $remote . '.part', $remote) || (@ftp_delete($c, $remote) && @ftp_rename($c, $remote . '.part', $remote)))) {
                throw new \RuntimeException('FTP upload failed for ' . $remote);
            }
        } finally {
            ftp_close($c);
        }
    }

    /**
     * Explicit FTPS through curl: TLS is required and the certificate and host name are verified
     * (delivery.ca_path may name a CA bundle). Upload to a temp name, then rename after the transfer.
     */
    private function ftps(array $d, string $host, string $password, string $local, string $remote): void
    {
        $name = basename($remote);
        $handle = fopen($local, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot read ' . $local);
        }
        $options = [
            CURLOPT_URL => 'ftp://' . $host . ':' . ((int)($d['port'] ?? 21) ?: 21) . '/'
                . implode('/', array_map('rawurlencode', explode('/', ltrim($remote, '/')))) . '.part',
            CURLOPT_PROTOCOLS => CURLPROTO_FTP | CURLPROTO_FTPS,
            CURLOPT_USERPWD => (string)($d['user'] ?? '') . ':' . $password,
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $handle,
            CURLOPT_INFILESIZE => (int)filesize($local),
            CURLOPT_USE_SSL => CURLUSESSL_ALL,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FTP_CREATE_MISSING_DIRS => false,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 600,
            // run in the target directory after the transfer
            CURLOPT_POSTQUOTE => ['RNFR ' . $name . '.part', 'RNTO ' . $name],
        ];
        if (($d['passive'] ?? true) === false) {
            $options[CURLOPT_FTPPORT] = '-';
        }
        if (($d['ca_path'] ?? '') !== '') {
            $options[CURLOPT_CAINFO] = (string)$d['ca_path'];
        }
        try {
            $client = $this->curlClient();
            $error = $client->run($options);
            if ($error !== null) {
                // some servers refuse RNTO over an existing file: delete it first, as the plain FTP path does
                rewind($handle);
                $options[CURLOPT_POSTQUOTE] = ['*DELE ' . $name, 'RNFR ' . $name . '.part', 'RNTO ' . $name];
                $error = $client->run($options);
            }
        } finally {
            fclose($handle);
        }
        if ($error !== null) {
            throw new \RuntimeException('FTPS upload failed for ' . $remote . ': ' . $error);
        }
    }

    /** @return object with run(array $curlOptions): ?string, the error text or null (a stand-in in the self-check) */
    protected function curlClient(): object
    {
        return new CurlClient();
    }

    /** @return object phpseclib3 SFTP (or a stand-in with the same methods) */
    protected function sftpClient(string $host, int $port, int $timeout = 30): object
    {
        $class = '\phpseclib3\Net\SFTP';
        if (!class_exists($class)) {
            throw new \RuntimeException('SFTP not available (phpseclib3 is not installed).');
        }
        return new $class($host, $port, $timeout);
    }

    /** Trust on first use: the first host key seen is stored in delivery.host_key, later ones must match before login. */
    private function sftp(Feed $feed, array $d, string $host, string $password, string $local, string $remote): void
    {
        $c = $this->sftpClient($host, (int)($d['port'] ?? 22) ?: 22);
        $blob = explode(' ', (string)$c->getServerPublicHostKey())[1] ?? '';
        if ($blob === '' || ($raw = base64_decode($blob, true)) === false) {
            throw new \RuntimeException('SFTP host key not received.');
        }
        $print = 'SHA256:' . rtrim(base64_encode(hash('sha256', $raw, true)), '=');
        $known = trim((string)($d['host_key'] ?? ''));
        if ($known !== '' && !hash_equals($known, $print)) {
            throw new \RuntimeException('SFTP host key changed (expected ' . $known . ', got ' . $print . '); upload refused.');
        }
        if (!$c->login((string)($d['user'] ?? ''), $password)) {
            throw new \RuntimeException('SFTP login refused.');
        }
        if ($known === '') {
            $feed->setSettings('delivery', ['host_key' => $print] + $d);
        }
        // SFTP v3 refuses to rename over an existing file
        if (!$c->put($remote . '.part', $local, 1)
            || !($c->rename($remote . '.part', $remote) || ($c->delete($remote) && $c->rename($remote . '.part', $remote)))) {
            throw new \RuntimeException('SFTP upload failed for ' . $remote);
        }
    }
}
