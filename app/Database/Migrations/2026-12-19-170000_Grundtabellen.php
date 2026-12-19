<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Grundtabellen nach dem API-Vertrag v1 (docs/api-vertrag.md). Deutsche Namen, Zeiten als DATETIME in
 * Europe/Berlin (app.appTimezone), Geld in Cent mit vier Nachkommastellen.
 */
class Grundtabellen extends Migration
{
    public function up(): void
    {
        // Verwaltungen (Vertrag 1, 2): Schlüsselkennung, öffentlicher Ed25519-Schlüssel, erlaubte IPs
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'name'          => ['type' => 'VARCHAR', 'constraint' => 100],
            'kid'           => ['type' => 'VARCHAR', 'constraint' => 64],
            'public_key'    => ['type' => 'CHAR', 'constraint' => 64, 'comment' => 'Ed25519, hex'],
            'ip_liste'      => ['type' => 'JSON', 'null' => true],
            'aktiv'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('kid');
        $this->forge->createTable('verwaltungen');

        // Webseiten (Vertrag 3)
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'verwaltung_id'  => ['type' => 'INT', 'unsigned' => true],
            'kennung'        => ['type' => 'VARCHAR', 'constraint' => 12],
            'name'           => ['type' => 'VARCHAR', 'constraint' => 191],
            'sprache'        => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'de'],
            'startstand'     => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'coming-soon'],
            'limit_tag_cent' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'faktor'         => ['type' => 'DECIMAL', 'constraint' => '8,3', 'default' => '1.000'],
            'verlauf_tage'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'stilprofil'     => ['type' => 'TEXT', 'null' => true],
            'geloescht_am'   => ['type' => 'DATETIME', 'null' => true, 'comment' => 'Beginn der Löschfrist'],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('kennung');
        $this->forge->addKey('verwaltung_id');
        $this->forge->createTable('webseiten');

        // Sitzungen (Vertrag 4)
        $this->forge->addField([
            'id'                 => ['type' => 'VARCHAR', 'constraint' => 40, 'comment' => 's_ + Zufall'],
            'webseite_id'        => ['type' => 'INT', 'unsigned' => true],
            'benutzer_id'        => ['type' => 'VARCHAR', 'constraint' => 64],
            'benutzer_name'      => ['type' => 'VARCHAR', 'constraint' => 191],
            'rechte'             => ['type' => 'JSON'],
            'ki_modelle'         => ['type' => 'JSON', 'null' => true],
            'knoepfe'            => ['type' => 'JSON', 'null' => true],
            'rueckkehr_url'      => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
            'dauer_min'          => ['type' => 'INT', 'unsigned' => true, 'default' => 480],
            'anmelde_hash'       => ['type' => 'CHAR', 'constraint' => 64, 'null' => true, 'comment' => 'SHA-256 des Einmal-Schlüssels'],
            'anmelde_gueltig_bis'=> ['type' => 'DATETIME', 'null' => true],
            'cookie_hash'        => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'angemeldet_am'      => ['type' => 'DATETIME', 'null' => true],
            'zuletzt_aktiv'      => ['type' => 'DATETIME', 'null' => true],
            'laeuft_ab'          => ['type' => 'DATETIME', 'null' => true],
            'beendet_am'         => ['type' => 'DATETIME', 'null' => true],
            'ip'                 => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'client'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('webseite_id');
        $this->forge->addKey('anmelde_hash');
        $this->forge->addKey('cookie_hash');
        $this->forge->createTable('sitzungen');

        // Bearbeitungssperre (Vertrag 10): genau eine je Webseite
        $this->forge->addField([
            'webseite_id'   => ['type' => 'INT', 'unsigned' => true],
            'art'           => ['type' => 'VARCHAR', 'constraint' => 16, 'comment' => 'sitzung | api_zugang'],
            'inhaber_id'    => ['type' => 'VARCHAR', 'constraint' => 40],
            'inhaber_name'  => ['type' => 'VARCHAR', 'constraint' => 191],
            'seit'          => ['type' => 'DATETIME'],
            'zuletzt_aktiv' => ['type' => 'DATETIME'],
            'bis'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('webseite_id', true);
        $this->forge->createTable('sperren');

        // Inhaltsadressierte Ablage (Vertrag 13.6): Datei liegt unter ablage/blobs/aa/bb/<sha256>
        $this->forge->addField([
            'sha256'     => ['type' => 'CHAR', 'constraint' => 64],
            'bytes'      => ['type' => 'BIGINT', 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('sha256', true);
        $this->forge->createTable('blobs');

        // Schnappschüsse: Manifest = { pfad: {sha256, bytes} }
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'webseite_id' => ['type' => 'INT', 'unsigned' => true],
            'zeit'        => ['type' => 'DATETIME'],
            'akteur_typ'  => ['type' => 'VARCHAR', 'constraint' => 16, 'comment' => 'sitzung | api_zugang | verwaltung | system'],
            'akteur_id'   => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'akteur_name' => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'aktion'      => ['type' => 'VARCHAR', 'constraint' => 40],
            'bemerkung'   => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'manifest'    => ['type' => 'JSON'],
            'dateien'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'bytes'       => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['webseite_id', 'zeit']);
        $this->forge->createTable('schnappschuesse');

        // Stände (Vertrag 5): eingefrorene Schnappschüsse mit Paket
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'webseite_id'     => ['type' => 'INT', 'unsigned' => true],
            'nummer'          => ['type' => 'INT', 'unsigned' => true],
            'schnappschuss_id'=> ['type' => 'INT', 'unsigned' => true],
            'benutzer_id'     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'benutzer_name'   => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'bemerkung'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'paket_sha256'    => ['type' => 'CHAR', 'constraint' => 64],
            'paket_bytes'     => ['type' => 'BIGINT', 'unsigned' => true],
            'dateien'         => ['type' => 'INT', 'unsigned' => true],
            'warnungen'       => ['type' => 'JSON', 'null' => true],
            'erstellt_am'     => ['type' => 'DATETIME'],
            'gueltig_bis'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['webseite_id', 'nummer']);
        $this->forge->createTable('staende');

        // API-Zugänge (Vertrag 11)
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'webseite_id'      => ['type' => 'INT', 'unsigned' => true],
            'bemerkung'        => ['type' => 'VARCHAR', 'constraint' => 191],
            'token_hash'       => ['type' => 'CHAR', 'constraint' => 64],
            'ip_liste'         => ['type' => 'JSON', 'null' => true],
            'rechte'           => ['type' => 'JSON'],
            'angelegt_von_id'  => ['type' => 'VARCHAR', 'constraint' => 64],
            'angelegt_von_name'=> ['type' => 'VARCHAR', 'constraint' => 191],
            'aktiv_bis'        => ['type' => 'DATETIME', 'null' => true],
            'zuletzt_benutzt'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'geloescht_am'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addKey('webseite_id');
        $this->forge->createTable('api_zugaenge');

        // KI-Läufe (Vertrag 11.2, 13): Text und Bild, asynchron
        $this->forge->addField([
            'id'                   => ['type' => 'VARCHAR', 'constraint' => 40],
            'webseite_id'          => ['type' => 'INT', 'unsigned' => true],
            'art'                  => ['type' => 'VARCHAR', 'constraint' => 16, 'comment' => 'text | bild'],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'wartet'],
            'stufe'                => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'standard'],
            'prompt'               => ['type' => 'TEXT'],
            'parameter'            => ['type' => 'JSON', 'null' => true],
            'akteur_typ'           => ['type' => 'VARCHAR', 'constraint' => 16],
            'akteur_id'            => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'akteur_name'          => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'zugang_id'            => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'zaehler'              => ['type' => 'JSON', 'null' => true],
            'ergebnis'             => ['type' => 'TEXT', 'null' => true],
            'dateien'              => ['type' => 'JSON', 'null' => true],
            'modell'               => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'token_ein'            => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'token_aus'            => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'token_cache'          => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'kosten_ek_cent'       => ['type' => 'DECIMAL', 'constraint' => '12,4', 'default' => '0.0000'],
            'kosten_vk_cent'       => ['type' => 'DECIMAL', 'constraint' => '12,4', 'default' => '0.0000'],
            'schnappschuss_vorher' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'schnappschuss_nachher'=> ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'gestartet_am'         => ['type' => 'DATETIME', 'null' => true],
            'beendet_am'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['webseite_id', 'status']);
        $this->forge->createTable('ki_laeufe');

        // Log (Vertrag 6)
        $this->forge->addField([
            'id'                   => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'webseite_id'          => ['type' => 'INT', 'unsigned' => true],
            'zeit'                 => ['type' => 'DATETIME'],
            'benutzer_id'          => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'benutzer_name'        => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'zugang_id'            => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'zugang_bemerkung'     => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'aktion'               => ['type' => 'VARCHAR', 'constraint' => 40],
            'details'              => ['type' => 'JSON', 'null' => true],
            'lauf_id'              => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'modell_stufe'         => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
            'modell'               => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'token_ein'            => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'token_aus'            => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'token_cache'          => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'kosten_ek_cent'       => ['type' => 'DECIMAL', 'constraint' => '12,4', 'null' => true],
            'kosten_vk_cent'       => ['type' => 'DECIMAL', 'constraint' => '12,4', 'null' => true],
            'faktor'               => ['type' => 'DECIMAL', 'constraint' => '8,3', 'null' => true],
            'dauer_s'              => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'dateien'              => ['type' => 'JSON', 'null' => true],
            'ergebnis'             => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
            'prompt'               => ['type' => 'TEXT', 'null' => true],
            'schnappschuss_vorher' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'schnappschuss_nachher'=> ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['webseite_id', 'zeit']);
        $this->forge->createTable('log');

        // Vorschauen (Vertrag: Arbeits-, Kunden- und API-Vorschau mit Zufallshost)
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'webseite_id'  => ['type' => 'INT', 'unsigned' => true],
            'zufall'       => ['type' => 'VARCHAR', 'constraint' => 20, 'comment' => 'Hostteil vor -<kennung>'],
            'art'          => ['type' => 'VARCHAR', 'constraint' => 16, 'comment' => 'arbeit | kunde | api'],
            'sitzung_id'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'zugang_id'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'kommentar'    => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'ausgegeben_von'=> ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
            'gueltig_bis'  => ['type' => 'DATETIME'],
            'widerrufen_am'=> ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('zufall');
        $this->forge->addKey('webseite_id');
        $this->forge->createTable('vorschauen');

        // Nonces und Idempotenz der Verwaltungs-API (Vertrag 2.2, 2.3)
        $this->forge->addField([
            'nonce' => ['type' => 'CHAR', 'constraint' => 32],
            'kid'   => ['type' => 'VARCHAR', 'constraint' => 64],
            'zeit'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('nonce', true);
        $this->forge->addKey('zeit');
        $this->forge->createTable('nonces');

        $this->forge->addField([
            'kid'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'schluessel'=> ['type' => 'VARCHAR', 'constraint' => 64],
            'status'    => ['type' => 'SMALLINT', 'unsigned' => true],
            'antwort'   => ['type' => 'MEDIUMTEXT'],
            'zeit'      => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['kid', 'schluessel'], true);
        $this->forge->createTable('idempotenz');
    }

    public function down(): void
    {
        foreach (['idempotenz', 'nonces', 'vorschauen', 'log', 'ki_laeufe', 'api_zugaenge', 'staende', 'schnappschuesse', 'blobs', 'sperren', 'sitzungen', 'webseiten', 'verwaltungen'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
