<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Libraries\Arbeitsstand;
use CodeIgniter\Database\Migration;
use CodeIgniter\I18n\Time;

/** Die erste Fassung hatte CHAR(14) für ein 16-Zeichen-Muster; Spalte weiten und Kennungen neu vergeben. */
class SchnappschussKennungLaenge extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('schnappschuesse', ['kennung' => ['name' => 'kennung', 'type' => 'CHAR', 'constraint' => 16, 'null' => true, 'comment' => 'yymmdd-xxxx-xxxx']]);

        foreach ($this->db->table('schnappschuesse')->select('id, zeit, kennung')->get()->getResultArray() as $z) {
            if (strlen((string) $z['kennung']) === 16) {
                continue;
            }
            $this->db->table('schnappschuesse')->where('id', (int) $z['id'])->update(['kennung' => Arbeitsstand::kennungNeu(Time::parse((string) $z['zeit']))]);
        }
    }

    public function down(): void
    {
    }
}
