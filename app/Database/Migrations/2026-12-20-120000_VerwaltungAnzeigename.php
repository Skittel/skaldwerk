<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * UI-Auftrag Phase 1 (20.12.2026, §2.2/§2.3): Die Oberfläche nennt das angebundene Verwaltungssystem mit
 * seiner Bezeichnung statt eines fest einprogrammierten Namens. verwaltungen.name ist die Betreiberbezeichnung
 * (z. B. „Kuratoron (admin-de01)“), anzeigename der Name für Benutzer („Kuratoron“); ohne anzeigename gilt name.
 */
class VerwaltungAnzeigename extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('verwaltungen', [
            'anzeigename' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'name', 'comment' => 'Bezeichnung des Verwaltungssystems in der Oberfläche; null = name'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('verwaltungen', 'anzeigename');
    }
}
