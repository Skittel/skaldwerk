<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Libraries\Arbeitsstand;
use CodeIgniter\Database\Migration;
use CodeIgniter\I18n\Time;

/**
 * Jeder Eintrag im Verlauf bekommt eine Kennung yymmdd-xxxx-xxxx (Stefan, 20.12.2026) –
 * zum Benennen in Rückfragen, Protokollen und der Verwaltung. Bestehende Zeilen werden nachgezogen.
 */
class SchnappschussKennung extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('schnappschuesse', [
            'kennung' => ['type' => 'CHAR', 'constraint' => 16, 'null' => true, 'after' => 'id', 'comment' => 'yymmdd-xxxx-xxxx'],
        ]);
        $this->db->query('ALTER TABLE `schnappschuesse` ADD UNIQUE KEY `kennung` (`kennung`)');

        foreach ($this->db->table('schnappschuesse')->select('id, zeit')->where('kennung', null)->get()->getResultArray() as $z) {
            $this->db->table('schnappschuesse')->where('id', (int) $z['id'])->update(['kennung' => Arbeitsstand::kennungNeu(Time::parse((string) $z['zeit']))]);
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('schnappschuesse', 'kennung');
    }
}
