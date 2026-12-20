<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

/** Seite „Vorschau“: der Arbeitsstand im Rahmen, umschaltbar zwischen Desktop und Mobil (Stefan, 20.12.2026). */
class Vorschauseite extends Editor
{
    public const ANSICHTEN = ['desktop' => [1280, 800, 'Desktop'], 'tablet' => [820, 1180, 'Tablet'], 'mobil' => [390, 844, 'Mobil']];

    public function index(): string
    {
        $ansicht = (string) $this->request->getGet('ansicht');
        $pfad    = ltrim(str_replace(['..', "\0"], '', (string) $this->request->getGet('pfad')), '/');

        return view('editor/vorschau', $this->ansicht() + [
            'ansicht'  => isset(self::ANSICHTEN[$ansicht]) ? $ansicht : 'desktop',
            'ansichten' => self::ANSICHTEN,
            'pfad'     => $pfad,
        ]);
    }
}
