<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Korrekturauftrag K1 (20.12.2026, §11.6): abgeschlossene Monate je Webseite festschreiben, damit die Monatsübersicht
 * erhalten bleibt, wenn Einzelprotokolle später nicht mehr vorliegen. Keine Prompts oder Antworttexte, nur Summen.
 */
class VerbrauchMonate extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'webseite_id'      => ['type' => 'INT', 'unsigned' => true],
            'monat'            => ['type' => 'CHAR', 'constraint' => 7], // JJJJ-MM, Projektzeitzone Europe/Berlin
            'laeufe'           => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'bilder'           => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'bild_erzeugt'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'bild_bearbeitet'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'fehlgeschlagen'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'token_ein'        => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'token_aus'        => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'token_cache'      => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'vk_cent'          => ['type' => 'DECIMAL', 'constraint' => '14,4', 'default' => 0], // zu den damaligen Konditionen, netto
            'ek_cent'          => ['type' => 'DECIMAL', 'constraint' => '14,4', 'default' => 0],
            'abgeschlossen_am' => ['type' => 'DATETIME'],
            'created_at'       => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['webseite_id', 'monat']);
        $this->forge->createTable('verbrauch_monate');
    }

    public function down(): void
    {
        $this->forge->dropTable('verbrauch_monate');
    }
}
