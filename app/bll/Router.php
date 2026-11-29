<?php
/**
 * BLL - REST router.
 * Maps "METHOD path" to a controller method. Paths can contain {id}.
 * Example: GET orders/{id}  ->  OrderController::show($request)
 */
class Router
{
    private array $routes = [];

    public function add(string $method, string $path, string $controller, string $action): void
    {
        $this->routes[] = [$method, trim($path, '/'), $controller, $action];
    }

    public function dispatch(string $method, string $path): void
    {
        $path = trim($path, '/');
        try {
            foreach ($this->routes as [$routeMethod, $routePath, $controller, $action]) {
                // Turn "orders/{id}/pay" into the regex "#^orders/(?P<id>\d+)/pay$#"
                $pattern = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $routePath) . '$#';
                if ($routeMethod === $method && preg_match($pattern, $path, $matches)) {
                    $request = new Request();
                    $request->params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                    (new $controller())->$action($request);
                    return;
                }
            }
            throw new ApiException('Recurso não encontrado: ' . $method . ' ' . $path, 404);
        } catch (ApiException $e) {
            Response::error($e->getMessage(), $e->getHttpStatus());
        } catch (PDOException $e) {
            error_log($e->getMessage());
            Response::error('Erro na base de dados.', 500);
        } catch (Throwable $e) {
            error_log((string) $e);
            Response::error('Erro interno do servidor.', 500);
        }
    }
}
