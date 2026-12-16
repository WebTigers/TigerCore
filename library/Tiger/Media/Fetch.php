<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Media_Fetch — download a public http(s) URL to a temp file, safely (TIGER-579).
 *
 * The server fetching a URL a caller names is a server-side request forgery surface: the caller could
 * name the cloud metadata service, a loopback admin port, or a box on the private network. So:
 *
 *  - **Only http/https on ports 80/443.** No other scheme, no port scanning of public hosts.
 *  - **Every address the host resolves to must be public** — loopback, private, link-local (incl.
 *    169.254.169.254), CGNAT (incl. 100.100.100.200), unique-local (incl. fd00:ec2::254), multicast,
 *    reserved, documentation and IPv4-mapped/NAT64 forms of any of those are refused. One bad address
 *    refuses the URL.
 *  - **The connection is PINNED to the address that was checked** (CURLOPT_RESOLVE), so a DNS answer
 *    that changes between the check and the connect (rebinding) cannot redirect the request.
 *  - **Redirects are followed by hand**, each hop re-parsed and re-checked the same way, capped.
 *  - **The size cap is enforced while streaming**: a declared Content-Length over the cap is refused
 *    before the body, and the write callback aborts the transfer the moment the running total passes it.
 *  - Connect + total timeouts; environment proxies disabled (a proxy would bypass the pin).
 *
 * Returns `['ok' => true, 'path', 'size', 'filename', 'content_type', 'final_url']` or
 * `['ok' => false, 'error' => <reason>]`. The caller owns (and must unlink) `path`.
 *
 * Reasons: `url` (not an http(s) URL / bad port / has credentials), `blocked` (resolves to a
 * non-public address), `dns` (does not resolve), `redirects` (too many), `too_large`, `http`
 * (a non-2xx answer), `network` (connect/timeout/transfer failure).
 */
class Tiger_Media_Fetch
{
    const MAX_REDIRECTS   = 5;
    const CONNECT_TIMEOUT = 10;
    const TIMEOUT         = 60;

    /** @var int byte cap */
    protected $_max;

    /** @var callable|null test seam: fn(string $host): string[] */
    protected $_resolver;

    /**
     * @param int           $maxBytes the size cap
     * @param callable|null $resolver host → list of IPs (tests); default = system DNS (A + AAAA)
     */
    public function __construct(int $maxBytes, ?callable $resolver = null)
    {
        $this->_max      = $maxBytes;
        $this->_resolver = $resolver;
    }

    /**
     * Download $url to a temp file.
     *
     * @param  string $url an absolute http(s) URL
     * @return array  see the class doc
     */
    public function fetch(string $url): array
    {
        $current = trim($url);
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = $this->target($current);
            if (isset($target['error'])) { return ['ok' => false, 'error' => $target['error']]; }

            $res = $this->_get($current, $target);
            if (isset($res['error'])) { return ['ok' => false, 'error' => $res['error']]; }

            if ($res['status'] >= 300 && $res['status'] < 400 && $res['location'] !== '') {
                @unlink($res['path']);
                $current = $this->_absolute($res['location'], $current);
                continue;
            }
            if ($res['status'] < 200 || $res['status'] >= 300) {
                @unlink($res['path']);
                return ['ok' => false, 'error' => 'http'];
            }
            return [
                'ok'           => true,
                'path'         => $res['path'],
                'size'         => $res['size'],
                'filename'     => $this->_filename($current, $res['disposition']),
                'content_type' => $res['content_type'],
                'final_url'    => $current,
            ];
        }
        return ['ok' => false, 'error' => 'redirects'];
    }

    /**
     * Parse + vet one URL: scheme, port, credentials, and every resolved address.
     *
     * @param  string $url
     * @return array  ['host','port','ip'] or ['error' => reason]
     */
    public function target(string $url): array
    {
        $p = parse_url($url);
        if (!is_array($p) || empty($p['host']) || empty($p['scheme'])) { return ['error' => 'url']; }
        $scheme = strtolower($p['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') { return ['error' => 'url']; }
        if (isset($p['user']) || isset($p['pass'])) { return ['error' => 'url']; }
        $port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);
        if (!static::allowedPort($port)) { return ['error' => 'url']; }

        $host = strtolower(trim($p['host'], '[]'));
        $ips  = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->_resolve($host);
        if (!$ips) { return ['error' => 'dns']; }
        foreach ($ips as $ip) {
            if (!static::isPublicIp($ip)) { return ['error' => 'blocked']; }
        }
        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    /**
     * May a fetch connect to this port? Only the standard web ports — never a port scan of a public host.
     *
     * @param  int  $port
     * @return bool
     */
    public static function allowedPort(int $port): bool
    {
        return $port === 80 || $port === 443;
    }

    /**
     * Is $ip a globally routable unicast address? False for anything an outbound fetch must not reach.
     *
     * @param  string $ip
     * @return bool
     */
    public static function isPublicIp(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) { return false; }

        if (strlen($bin) === 16) {
            // IPv4-mapped (::ffff:a.b.c.d), IPv4-compatible (::a.b.c.d) and NAT64 (64:ff9b::a.b.c.d) carry
            // an IPv4 address — judge the address they carry.
            $mapped = substr($bin, 0, 12);
            if ($mapped === str_repeat("\0", 10) . "\xff\xff" || $mapped === str_repeat("\0", 12)
                || substr($bin, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
                return self::isPublicIp((string) inet_ntop(substr($bin, 12)));
            }
            foreach (['::/128', '::1/128', 'fe80::/10', 'fc00::/7', 'ff00::/8', '2001:db8::/32',
                      '100::/64', '2001::/23', '2002::/16', '64:ff9b:1::/48'] as $cidr) {
                if (self::_inCidr($bin, $cidr)) { return false; }
            }
            return true;
        }

        foreach (['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
                  '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
                  '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4'] as $cidr) {
            if (self::_inCidr($bin, $cidr)) { return false; }
        }
        return true;
    }

    /** Does the packed address $bin fall in $cidr (same family)? */
    protected static function _inCidr(string $bin, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netBin = inet_pton($net);
        if ($netBin === false || strlen($netBin) !== strlen($bin)) { return false; }
        $bits  = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (strncmp($bin, $netBin, $bytes) !== 0) { return false; }
        $rem = $bits % 8;
        if ($rem === 0) { return true; }
        $mask = (0xff << (8 - $rem)) & 0xff;
        return (ord($bin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }

    /** System DNS: every A + AAAA record for $host. */
    protected function _resolve(string $host): array
    {
        if ($this->_resolver) { return array_values((array) call_user_func($this->_resolver, $host)); }
        $ips = [];
        foreach ((array) @gethostbynamel($host) as $ip) { if ($ip) { $ips[] = $ip; } }
        foreach ((array) @dns_get_record($host, DNS_AAAA) as $r) {
            if (!empty($r['ipv6'])) { $ips[] = $r['ipv6']; }
        }
        return array_values(array_unique($ips));
    }

    /**
     * One GET, pinned to the vetted address, body streamed to a temp file under the cap.
     *
     * @return array ['status','location','content_type','disposition','path','size'] or ['error']
     */
    protected function _get(string $url, array $target): array
    {
        $path = tempnam(sys_get_temp_dir(), 'tgfetch');
        $fh   = $path ? fopen($path, 'wb') : false;
        if (!$fh) { return ['error' => 'network']; }

        $max     = $this->_max;
        $total   = 0;
        $over    = false;
        $headers = [];
        $ip      = strpos($target['ip'], ':') !== false ? '[' . $target['ip'] . ']' : $target['ip'];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE         => [$target['host'] . ':' . $target['port'] . ':' . $ip],
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY           => '',
            CURLOPT_NOPROXY         => '*',
            CURLOPT_CONNECTTIMEOUT  => self::CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT         => self::TIMEOUT,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
            CURLOPT_USERAGENT       => 'Tiger-Media-Fetch/1.0',
            CURLOPT_HTTPHEADER      => ['Accept: */*'],
            CURLOPT_HEADERFUNCTION  => static function ($ch, $line) use (&$headers, &$over, $max) {
                $len = strlen($line);
                if (preg_match('/^HTTP\//i', $line)) { $headers = []; return $len; }   // a new response
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                    if (isset($headers['content-length']) && (int) $headers['content-length'] > $max) {
                        $over = true;
                        return -1;                       // refuse before the body
                    }
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION   => static function ($ch, $chunk) use ($fh, &$total, &$over, $max) {
                $total += strlen($chunk);
                if ($total > $max) { $over = true; return -1; }   // abort mid-stream
                return (int) fwrite($fh, $chunk);
            },
        ]);
        $ok     = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        fclose($fh);

        if ($over) { @unlink($path); return ['error' => 'too_large']; }
        if ($ok === false) { @unlink($path); return ['error' => 'network']; }

        return [
            'status'       => $status,
            'location'     => (string) ($headers['location'] ?? ''),
            'content_type' => strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0])),
            'disposition'  => (string) ($headers['content-disposition'] ?? ''),
            'path'         => $path,
            'size'         => $total,
        ];
    }

    /** Resolve a Location header against the URL it came from. */
    protected function _absolute(string $location, string $base): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) { return $location; }
        $b = parse_url($base);
        $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (strpos($location, '//') === 0) { return $b['scheme'] . ':' . $location; }
        if (strpos($location, '/') === 0) { return $origin . $location; }
        $dir = isset($b['path']) ? preg_replace('#/[^/]*$#', '/', $b['path']) : '/';
        return $origin . ($dir ?: '/') . $location;
    }

    /** The file's name: Content-Disposition's, else the URL path's last segment, else `download`. */
    protected function _filename(string $url, string $disposition): string
    {
        if ($disposition !== '' && preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m)) {
            $name = basename(rawurldecode(trim($m[1])));
        } else {
            $name = basename(rawurldecode((string) parse_url($url, PHP_URL_PATH)));
        }
        $name = preg_replace('/[\x00-\x1f\/\\\\]/', '', (string) $name);
        return ($name === '' || $name === '.' || $name === '..') ? 'download' : $name;
    }
}
