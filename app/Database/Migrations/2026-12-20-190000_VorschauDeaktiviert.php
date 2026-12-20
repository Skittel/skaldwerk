<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** UI-Auftrag Phase 5 (20.12.2026, §42): Kundenvorschau deaktivieren und erneut aktivieren – getrennt vom dauerhaften Widerruf. */
class VorschauDeaktiviert extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('vorschauen', ['deaktiviert_am' => ['type' => 'DATETIME', 'null' => true, 'after' => 'widerrufen_am']]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('vorschauen', 'deaktiviert_am');
    }
}
