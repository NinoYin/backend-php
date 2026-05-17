<?php
  declare(strict_types=1);
  namespace App\Utils;

  class Request {
    private string $method;
    private string $path;
    private array $body;
    private array $query;
    private array $headers;
    private array $routeParams;
    private ?array $user = null;

    public function __construct() {
      $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
      $this->path = $this->detectPath();
      $this->query = $this-> $_GET ?? [];
      $this->headers = $this->detectHeaders();
      $this->body = $this->detectBody();
    }

    private function detectPath(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        $basePath = rtrim($_ENV['APP_BASE_PATH'] ?? '', '/');

        $prefixes = array_filter([
            $basePath . '/public',
            $basePath,
        ]);

        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($uri, $prefix)) {
                $uri = substr($uri, strlen($prefix));
                break;
            }
        }

        $uri = '/' . trim($uri, '/');

        return $uri === '/' ? '/' : rtrim($uri, '/');
    }

    private function detectHeaders(): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $key => $value) {
                $headers[strtolower($key)] = $value;
            }

            return $headers;
        }

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$headerName] = $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }

        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['content-length'] = $_SERVER['CONTENT_LENGTH'];
        }

        return $headers;
    }

    private function detectBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $contentType = strtolower((string) ($this->headers['content-type'] ?? ''));

        if ($raw !== '' && str_contains($contentType, 'application/json')) {
            $decoded = json_decode($raw, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new AppError('JSON inválido', 400);
            }

            return is_array($decoded) ? $decoded : [];
        }

        return $_POST ?? [];
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function body(): array
    {
        return $this->body;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function allQuery(): array
    {
        return $this->query;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function param(string $name, mixed $default = null): mixed
    {
        return $this->routeParams[$name] ?? $default;
    }

    public function setUser(array $user): void
    {
        $this->user = $user;
    }

    public function user(): ?array
    {
        return $this->user;
    }
  }

?>