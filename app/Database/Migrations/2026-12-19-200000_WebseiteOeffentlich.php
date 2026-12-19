<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Vorbereitung auf eigenständiges Hosting (Entscheidung 19.12.2026): Felder werden über die API
 * angenommen und zurückgegeben, die öffentliche Auslieferung selbst folgt später.
 */
class WebseiteOeffentlich extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('webseiten', [
            'oeffentlich'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'stilprofil', 'comment' => 'Skaldwerk liefert die Seite selbst öffentlich aus (noch ohne Wirkung)'],
            'oeffentlich_stand'    => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'oeffentlich', 'comment' => 'Nummer des veröffentlichten Stands; null = neuester'],
            'zugriffslog_stunden'  => ['type' => 'INT', 'unsigned' => true, 'default' => 72, 'after' => 'oeffentlich_stand', 'comment' => 'Aufbewahrung des Zugriffsprotokolls; 0 = kein Protokoll'],
            'nicht_oeffentlich_url'=> ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true, 'after' => 'zugriffslog_stunden', 'comment' => 'Weiterleitungsziel, solange nicht öffentlich'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('webseiten', ['oeffentlich', 'oeffentlich_stand', 'zugriffslog_stunden', 'nicht_oeffentlich_url']);
    }
}
