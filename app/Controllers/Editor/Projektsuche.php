<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Farbanalyse;
use App\Libraries\Suche;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Projektweite Suche und Farbanalyse für den Werkzeugbereich „Suche“ (Editor-Modernisierung, 20.12.2026,
 * §22–§27). Nur der Arbeitsstand der Webseite dieser Sitzung (EditorBasis bindet Mandant und Rechte);
 * auch im Lesemodus erlaubt. POST, damit Suchbegriffe nicht in Zugriffsprotokollen landen; nichts wird geloggt.
 */
class Projektsuche extends EditorBasis
{
    public function text(): ResponseInterface
    {
        $begriff = str_replace("\r\n", "\n", (string) $this->request->getPost('q'));
        $erg = (new Suche($this->dateien))->text($begriff, [
            'gross'  => $this->request->getPost('gross') === '1',
            'wort'   => $this->request->getPost('wort') === '1',
            'regex'  => $this->request->getPost('regex') === '1',
            'system' => $this->request->getPost('system') === '1',
            'filter' => (string) $this->request->getPost('filter'),
            'ab'     => (int) $this->request->getPost('ab'),
            'max'    => (int) ($this->request->getPost('max') ?: Suche::MAX_TREFFER),
        ]);
        if (isset($erg['fehler'])) {
            return $this->json(false, ['meldung' => $erg['fehler']], 422);
        }

        return $this->json(true, $erg);
    }

    public function farben(): ResponseInterface
    {
        return $this->json(true, (new Farbanalyse($this->dateien))->palette($this->request->getPost('system') === '1'));
    }
}
