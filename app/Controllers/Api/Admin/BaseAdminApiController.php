<?php

namespace App\Controllers\Api\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Base API Controller untuk endpoint Admin JSON:
 * Menyeragamkan parsing JSON/form payload, validasi, envelope error, dan penyegaran CSRF token.
 */
abstract class BaseAdminApiController extends BaseController
{
    /**
     * Ambil payload dari JSON body atau POST/raw input.
     *
     * @return array<string, mixed>
     */
    protected function getPayload(): array
    {
        $contentType = $this->request->getHeaderLine('Content-Type');
        if (str_contains(strtolower($contentType), 'application/json')) {
            $json = $this->request->getJSON(true);

            return is_array($json) ? $json : [];
        }

        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }

        $raw = $this->request->getRawInput();

        return is_array($raw) ? $raw : [];
    }

    protected function toBool(mixed $value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === null || $value === '') {
            return $default;
        }
        $str = strtolower(trim((string) $value));

        return in_array($str, ['1', 'true', 't', 'yes', 'on'], true);
    }

    protected function jsonSuccess(array $payload, int $statusCode = 200): ResponseInterface
    {
        $payload['csrf_token'] = csrf_hash();

        return $this->response->setStatusCode($statusCode)->setJSON($payload);
    }

    protected function jsonError(string $message, int $statusCode = 422, array $errors = []): ResponseInterface
    {
        $body = [
            'status'     => 'ERROR',
            'message'    => $message,
            'csrf_token' => csrf_hash(),
        ];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->response->setStatusCode($statusCode)->setJSON($body);
    }
}
