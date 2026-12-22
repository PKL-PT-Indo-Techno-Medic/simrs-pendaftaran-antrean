<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\AntreanLoketModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Endpoint publik Display TV Ruang Tunggu (read-only, tanpa PII).
 */
class DisplayController extends BaseController
{
    public function status(): ResponseInterface
    {
        $zonaRaw = $this->request->getGet('zona');
        $zona    = is_numeric($zonaRaw) ? (int) $zonaRaw : null;

        return $this->response->setJSON([
            'status' => 'OK',
            'data'   => (new AntreanLoketModel())->getDisplaySnapshot($zona),
        ]);
    }

    /**
     * Server-Sent Events (SSE) stream untuk pembaruan Display TV real-time.
     * Menggunakan retry 2500ms agar kompatibel dengan php spark serve maupun Apache/Nginx.
     */
    public function stream(): ResponseInterface
    {
        $zonaRaw  = $this->request->getGet('zona');
        $zona     = is_numeric($zonaRaw) ? (int) $zonaRaw : null;
        $snapshot = (new AntreanLoketModel())->getDisplaySnapshot($zona);

        $body = "retry: 2500\n"
            . "event: display_update\n"
            . 'data: ' . json_encode($snapshot) . "\n\n";

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/event-stream')
            ->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->setHeader('X-Accel-Buffering', 'no')
            ->setBody($body);
    }
}
