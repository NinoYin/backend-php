<?php
  declare(strict_types=1);

  namespace App\Utils;

  class Router {
    private array $routes = [];

    public function get(string $path, callable $handler, array $middleware = []): void {
      $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable $handler, array $middleware = []): void {
      $this->addRoute('POST', $path, $handler, $middleware);
    }

    public function patch(string $path, callable $handler, array $middleware = []): void {
      $this->addRoute('PATCH', $path, handler, $middleware);
    }

    public function delete(string $path, callable $handler, array $middleware = []): void {
      $this->addRoute('DELETE', $path, handler, $middleware);
    }

    private function addRoute(string $method, string $path, callable $handler, array $middleware): void {
      $this->routes[] = [
        'method' => strtoupper($method),
        'path' => $this->normalizePath($path),
        'handler' => $handler,
        'middleware' => $middleware
      ];
    }

    public function dispatch(Request $request): void
    {
        $requestMethod = $request->method();
        $requestPath = $this->normalizePath($request->path());

        $allowedMethods = [];

        foreach ($this->routes as $route) {
            $paramNames = [];
            $regex = $this->buildRegex($route['path'], $paramNames);

            if (!preg_match($regex, $requestPath, $matches)) {
                continue;
            }

            if ($route['method'] !== $requestMethod) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($paramNames as $paramName) {
                $params[$paramName] = $matches[$paramName] ?? null;
            }

            $request->setRouteParams($params);

            foreach ($route['middleware'] as $middleware) {
                $middleware($request);
            }

            $result = call_user_func($route['handler'], $request);

            if (is_array($result) && array_key_exists('status', $result) && array_key_exists('data', $result)) {
                Response::json($result['data'], (int) $result['status']);
            }

            Response::json($result ?? [], 200);
        }

        if ($allowedMethods !== []) {
            throw new AppError('Método no permitido', 405);
        }

        throw new AppError('Ruta no encontrada', 404);
    }

    private function buildRegex(string $path, array &$paramNames): string
    {
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $matches) use (&$paramNames): string {
            $paramNames[] = $matches[1];
            return '(?<' . $matches[1] . '>[^/]+)';
        }, $path);

        return '#^' . $regex . '$#';
    }

    private function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
  }

?>