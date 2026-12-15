<?php
declare(strict_types=1);

namespace Ayu\Core;

final class View
{
    public function __construct(private readonly App $app)
    {
    }

    /** Render a template inside a layout and return the HTML. */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = $this->partial($template, $data);
        if ($layout === null) {
            return $content;
        }
        return $this->partial($layout, $data + ['content' => $content]);
    }

    public function partial(string $template, array $data = []): string
    {
        $file = AYU_ROOT . '/views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $template");
        }
        $app = $this->app;
        $auth = $app->auth;
        $user = $auth->user();
        $view = $this;
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
