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
}
