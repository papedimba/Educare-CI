<?php
declare(strict_types=1);

namespace App\Core;

/** Routeur minimal : {uuid} (UUID v4) et {id} (segment) comme paramètres. */
final class Router
{
    /** @var list<array{method:string,regex:string,handler:array{0:class-string,1:string},middleware:list<string>}> */
    private array $routes = [];

    /** @param array{0:class-string,1:string} $handler @param list<string> $middleware */
    public function add(string $method, string $pattern, array $handler, array $middleware = []): void
    {
        $regex = preg_replace_callback(
            '#\{(\w+)\}#',
            static fn (array $m): string => $m[1] === 'uuid'
                ? '(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})'
                : '(?P<' . $m[1] . '>[A-Za-z0-9_-]+)',
            rtrim($pattern, '/') ?: '/'
        );
        $this->routes[] = ['method' => $method, 'regex' => '#^' . $regex . '$#', 'handler' => $handler, 'middleware' => $middleware];
    }

    public function get(string $p, array $h, array $m = []): void { $this->add('GET', $p, $h, $m); }
    public function post(string $p, array $h, array $m = []): void { $this->add('POST', $p, $h, $m); }

    /** @return array{handler:array{0:class-string,1:string},params:array<string,string>,middleware:list<string>}|null */
    public function match(string $method, string $path): ?array
    {
        foreach ($this->routes as $r) {
            if ($r['method'] === $method && preg_match($r['regex'], $path, $m) === 1) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return ['handler' => $r['handler'], 'params' => $params, 'middleware' => $r['middleware']];
            }
        }
        return null;
    }
}
