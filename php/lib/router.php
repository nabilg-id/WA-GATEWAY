<?php
declare(strict_types=1);

/**
 * Router sederhana tanpa dependency.
 *
 * Format route: 'GET /devices/{id}/replies'
 * Placeholder {id} menangkap satu segmen dan cocokkan nama parameternya.
 */

final class Router
{
    /** @var array<string,array<int,array{0:string,1:callable}>> */
    private $routes = [];

    private function __construct()
    {
    }

    public static function make(): self
    {
        return new self();
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $this->routes[$method][] = [$pattern, $handler];
    }

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    /**
     * Jalankan route yang cocok.
     *
     * @param string               $method
     * @param string               $path tanpa query string, selalu diawali '/'
     * @param array<string,string> $params placeholder yang terisi
     */
    public function dispatch(string $method, string $path, array $params): void
    {
        $method = strtoupper($method);

        // OPTIONS untuk CORS preflight
        if ($method === 'OPTIONS') {
            ApiResponse::ok(null, null, 204);
        }

        $pathMatchedAnyMethod = false;

        foreach ($this->routes as $m => $list) {
            foreach ($list as $route) {
                [$pattern, $handler] = $route;

                $captured = self::match($pattern, $path);
                if ($captured === null) {
                    continue;
                }

                $pathMatchedAnyMethod = true;

                if ($m !== $method) {
                    continue;
                }

                $merged = array_merge($params, $captured);
                $handler($merged);
                return; // handler wajib memanggil ApiResponse::* yang exit
            }
        }

        if ($pathMatchedAnyMethod) {
            ApiResponse::methodNotAllowed();
        }

        ApiResponse::notFound('Endpoint tidak ditemukan: ' . $method . ' ' . $path);
    }

    /**
     * Cocokkan path dengan pattern.
     *
     * @return array<string,string>|null null kalau tidak cocok
     */
    public static function match(string $pattern, string $path): ?array
    {
        if ($pattern === $path) {
            return [];
        }

        // pattern harus punya placeholder kalau path tidak sama
        $pSegs = explode('/', trim($pattern, '/'));
        $aSegs = explode('/', trim($path, '/'));

        if (count($pSegs) !== count($aSegs)) {
            return null;
        }

        $out = [];

        foreach ($pSegs as $i => $seg) {
            if (strlen($seg) > 2 && $seg[0] === '{' && substr($seg, -1) === '}') {
                $name = substr($seg, 1, -1);
                // value harus ter-URL-decode dan tidak boleh kosong
                $val = rawurldecode($aSegs[$i]);
                if ($val === '') {
                    return null;
                }
                $out[$name] = $val;
                continue;
            }

            if ($seg !== $aSegs[$i]) {
                return null;
            }
        }

        return $out;
    }
}