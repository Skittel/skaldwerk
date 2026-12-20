<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * UI-Auftrag Phase 4 (20.12.2026): Kurztitel je Schnappschuss (aus der KI-Zusammenfassung, §27) und historische
 * Vorschauen (§30): ein Vorschaueintrag kann auf einen Schnappschuss zeigen und liefert dann dessen Dateien aus.
 */
class VerlaufTitelHistorisch extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('schnappschuesse', ['titel' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'after' => 'bemerkung']]);
        $this->forge->addColumn('vorschauen', ['schnappschuss_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'after' => 'zugang_id']]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('schnappschuesse', 'titel');
        $this->forge->dropColumn('vorschauen', 'schnappschuss_id');
    }
}
