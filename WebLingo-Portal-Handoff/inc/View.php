<?php

class View
{
    public static function render($view, $data = array(), $layout = 'layout')
    {
        $viewFile = __DIR__ . '/../views/' . $view . '.php';
        if (!is_file($viewFile)) {
            throw new Exception('View not found: ' . $view);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $viewFile;
        $content = ob_get_clean();
        $layoutFile = __DIR__ . '/../views/' . $layout . '.php';
        require $layoutFile;
    }

    public static function partial($view, $data = array())
    {
        $viewFile = __DIR__ . '/../views/' . $view . '.php';
        if (!is_file($viewFile)) {
            return;
        }
        extract($data, EXTR_SKIP);
        require $viewFile;
    }
}
