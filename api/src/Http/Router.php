<?php
declare(strict_types=1);

namespace SproutDesk\Http;

final class Router
{
    private array $routes = [];

    /** @param string[]|null $roles who may call it; null means no sign-in needed */
    public function add(string $method, string $pattern, ?array $roles, callable $handler): void
    {
        $regex = '#^' . preg_replace('/\{(\w+)\}/', '(?P<$1>\d{1,9})', $pattern) . '$#';
        $this->routes[] = compact('method', 'regex', 'roles', 'handler');
    }

    /** @return array{0: ?array, 1: callable, 2: int[]} roles, handler, path parameters */
    public function match(string $method, string $path): array
    {
        $pathExists = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $match)) {
                continue;
            }
            $pathExists = true;
            if ($route['method'] === $method) {
                $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);

                return [$route['roles'], $route['handler'], array_map('intval', array_values($params))];
            }
        }
        throw $pathExists
            ? new HttpError(405, 'That method is not allowed here.')
            : new HttpError(404, 'Not found.');
    }
}
