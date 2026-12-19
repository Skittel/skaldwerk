<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Controller;

class Start extends Controller
{
    public function index(): string
    {
        return view('start');
    }

    /** Unbekannter Host (nicht unter unserer Domain) */
    public function fremd(): \CodeIgniter\HTTP\ResponseInterface
    {
        return $this->response->setStatusCode(404)->setBody(view('editor/hinweis', ['text' => 'Dieser Hostname gehört nicht zu Skaldwerk.', 'rueckkehr' => null, 'kennung' => null]));
    }
}
