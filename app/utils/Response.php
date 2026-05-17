<?php
  declare(strict_types=1);
  namespace App\Utils;

  class Response {
    public static function json(mixed $data, int $status = 200): never {
      http_response_code($status);
      echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
      );
      exit;
    }
  }

?>