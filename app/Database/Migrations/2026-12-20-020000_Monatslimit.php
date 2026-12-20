<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Aus dem Tageslimit wird ein Monatslimit (Stefan, 20.12.2026): Spalte umbenannt, Wert bleibt. */
class Monatslimit extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('webseiten', ['limit_tag_cent' => ['name' => 'limit_monat_cent', 'type' => 'INT', 'unsigned' => true, 'null' => true, 'comment' => 'Monatslimit der KI-Kosten in VK-Cent, null = unbegrenzt']]);
    }

    public function down(): void
    {
        $this->forge->modifyColumn('webseiten', ['limit_monat_cent' => ['name' => 'limit_tag_cent', 'type' => 'INT', 'unsigned' => true, 'null' => true]]);
    }
}
