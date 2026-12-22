<?php
declare(strict_types=1);

namespace App\Core;

/** Renders plain PHP templates from app/Views inside a layout. */
final class View
{
    /** @var string[] extra scripts a page asks for, e.g. ['charts'] */
    public static array $scripts = [];

    public static function render(string $view, array $data = [], string $layout = 'app'): void
    {
        self::$scripts = [];
        $data['content'] = self::partial($view, $data);
        $data['scripts'] = self::$scripts;
        echo self::partial('layouts/' . $layout, $data);
    }

    public static function partial(string $view, array $data = []): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . '/app/Views/' . $view . '.php';
        return (string) ob_get_clean();
    }
}
