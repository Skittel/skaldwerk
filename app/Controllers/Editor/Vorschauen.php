<?php

declare(strict_types=1);

namespace App\Controllers\Editor;

use App\Libraries\Hostweiche;
use App\Libraries\Kundenvorschau;
use CodeIgniter\HTTP\ResponseInterface;

use App\Models\SitzungModel;

/** Kundenvorschau-Links im Editor (Recht vorschau_kunde). */

class Vorschauen extends Editor
{
    public function index(): string
    {
        return view('editor/vorschauen', $this->ansicht() + [
            'liste'  => array_map(fn (array $v) => Kundenvorschau::darstellen($v, $this->webseite), Kundenvorschau::liste((int) $this->webseite['id'])),
            'dauern' => Kundenvorschau::DAUERN,
            'darf'   => $this->darf('vorschau_kunde'),
            'zugaenge' => in_array('api_zugang', SitzungModel::rechte($this->sitzung), true) ? Zugaenge::datenFuer($this->webseite, $this->sitzung, $this->darf('api_zugang')) : [],
        ]);
    }

    public function anlegen(): ResponseInterface
    {
        if (! $this->darf('vorschau_kunde')) {
            return $this->zu('Dafür fehlt das Recht „vorschau_kunde“.', 'fehler');
        }
        $v = Kundenvorschau::anlegen($this->webseite, (int) $this->request->getPost('tage'), trim((string) $this->request->getPost('kommentar')), (string) $this->sitzung['benutzer_name'], $this->sitzung['id'], ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']]);

        return $this->zu('Kundenvorschau angelegt: ' . Kundenvorschau::url($v, $this->webseite), 'ok');
    }

    public function widerrufen(): ResponseInterface
    {
        if (! $this->darf('vorschau_kunde')) {
            return $this->zu('Dafür fehlt das Recht „vorschau_kunde“.', 'fehler');
        }
        $v = db_connect()->table('vorschauen')->where('id', (int) $this->request->getPost('id'))->where('webseite_id', $this->webseite['id'])->where('art', 'kunde')->get()->getRowArray();
        if ($v === null) {
            return $this->zu('Vorschau unbekannt.', 'fehler');
        }
        if ($v['widerrufen_am'] === null) {
            Kundenvorschau::widerrufen($v, $this->webseite, ['id' => $this->sitzung['benutzer_id'], 'name' => $this->sitzung['benutzer_name']], 'editor');
        }

        return $this->zu('Kundenvorschau widerrufen.', 'ok');
    }

    private function zu(string $meldung, string $art): ResponseInterface
    {
        return redirect()->to(Hostweiche::url('/vorschauen'))->with('meldung', $meldung)->with('meldung_art', $art);
    }
}
