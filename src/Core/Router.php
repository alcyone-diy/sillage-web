<?php
namespace App\Core;

class Router {
    /**
     * Registered routes indexed by normalized path then HTTP method.
     *
     * @var array<string, array<string, array{handler: callable|array, middleware: array}>>
     */
    private array $routes = [];

    /** @var callable[] */
    private array $globalMiddleware = [];

    public function addMiddleware(callable $middleware): self {
        $this->globalMiddleware[] = $middleware;
        return $this;
    }

    public function get(string $path, callable|array $handler, array $middleware = []): self {
        return $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|array $handler, array $middleware = []): self {
        return $this->addRoute('POST', $path, $handler, $middleware);
    }

    /**
     * @param string[] $methods
     */
    public function match(array $methods, string $path, callable|array $handler, array $middleware = []): self {
        foreach ($methods as $method) {
            $this->addRoute($method, $path, $handler, $middleware);
        }
        return $this;
    }

    private function addRoute(string $method, string $path, callable|array $handler, array $middleware = []): self {
        $normalizedPath = trim($path, '/');
        $normalizedMethod = strtoupper($method);
        $this->routes[$normalizedPath][$normalizedMethod] = [
            'handler' => $handler,
            'middleware' => $middleware,
        ];
        return $this;
    }

    public function dispatch(string $route, string $method): void {
        $normalizedPath = trim($route, '/');
        $normalizedMethod = strtoupper($method);
        $lookupMethod = ($normalizedMethod === 'HEAD') ? 'GET' : $normalizedMethod;
        $isApi = ($normalizedPath === 'api' || str_starts_with($normalizedPath, 'api/'));

        if (!isset($this->routes[$normalizedPath])) {
            $this->sendNotFound($isApi);
            return;
        }

        $methodsForRoute = $this->routes[$normalizedPath];
        if (!isset($methodsForRoute[$lookupMethod])) {
            $this->sendMethodNotAllowed(array_keys($methodsForRoute), $isApi);
            return;
        }

        $entry = $methodsForRoute[$lookupMethod];
        $middlewares = array_merge($this->globalMiddleware, $entry['middleware']);

        foreach ($middlewares as $middleware) {
            if ($middleware($normalizedPath, $normalizedMethod) === false) {
                return;
            }
        }

        $this->invokeHandler($entry['handler']);
    }

    private function invokeHandler(callable|array $handler): void {
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0]) && is_string($handler[1])) {
            [$class, $action] = $handler;
            $controller = new $class();
            $controller->$action();
            return;
        }

        $handler();
    }

    private function sendNotFound(bool $isApi): void {
        http_response_code(404);
        if ($isApi) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Not Found']);
            return;
        }
        require SRC_PATH . '/Views/404.php';
    }

    /**
     * @param string[] $allowedMethods
     */
    private function sendMethodNotAllowed(array $allowedMethods, bool $isApi): void {
        http_response_code(405);
        header('Allow: ' . implode(', ', $allowedMethods));
        if ($isApi) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Method Not Allowed']);
            return;
        }
        echo 'Method Not Allowed';
    }
}
