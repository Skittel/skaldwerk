<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Zusammenfassung je Schnappschuss (Stefan, 20.12.2026: „ich möchte die zusammenfassung im verlauf.
 * auch für änderungen in dateien. die kosten gehen auf mich als betreiber.“). Der KI-Worker füllt sie nach.
 */
class SchnappschussZusammenfassung extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('schnappschuesse', [
            'zusammenfassung'        => ['type' => 'TEXT', 'null' => true, 'after' => 'bemerkung'],
            'zusammenfassung_status' => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => false, 'default' => 'wartet', 'after' => 'zusammenfassung', 'comment' => 'wartet | fertig | fehler'],
        ]);
        $this->db->query('ALTER TABLE schnappschuesse ADD INDEX zusammenfassung_status (zusammenfassung_status, id)');
    }

    public function down(): void
    {
        $this->forge->dropColumn('schnappschuesse', ['zusammenfassung', 'zusammenfassung_status']);
    }
}
