<?php
declare(strict_types=1);

namespace App;

/** Renders app/templates/<name>.php inside layout.php. */
final class View
{
    /** @param array<string,mixed> $shared */
    public function __construct(private Lang $lang, private array $config, private array $shared = [])
    {
    }

    /** @param array<string,mixed> $vars */
    public function render(string $template, array $vars = [], string $layout = 'layout'): string
    {
        $vars += $this->shared + ['L' => $this->lang, 'config' => $this->config];
        $content = $this->partial($template, $vars);
        return $layout === '' ? $content : $this->partial($layout, $vars + ['content' => $content]);
    }

    /** @param array<string,mixed> $vars */
    public function partial(string $template, array $vars): string
    {
        $vars += $this->shared + ['L' => $this->lang, 'config' => $this->config];
        extract($vars, EXTR_SKIP);
        ob_start();
        require ROOT . '/app/templates/' . $template . '.php';
        return (string) ob_get_clean();
    }
}
