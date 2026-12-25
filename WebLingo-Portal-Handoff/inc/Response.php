<?php

class Response
{
    public static function json($data, $status = 200, $headers = array())
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        if (!isset($headers['Cache-Control'])) {
            header('Cache-Control: no-store');
        }
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error($message, $status = 400, $extra = array(), $headers = array())
    {
        $body = array('error' => $message);
        foreach ($extra as $key => $value) {
            $body[$key] = $value;
        }
        self::json($body, $status, $headers);
    }

    public static function noContent($status = 204, $headers = array())
    {
        http_response_code($status);
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        exit;
    }

    public static function html($html, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        exit;
    }

    public static function redirect($path)
    {
        header('Location: ' . url($path));
        exit;
    }

    public static function widgetJson($data, $status = 200, $headers = array())
    {
        $headers = array_merge(array(
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type',
            'Vary' => 'Origin',
        ), $headers);
        self::json($data, $status, $headers);
    }
}
