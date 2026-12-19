<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class VerwaltungModel extends Model
{
    protected $table         = 'verwaltungen';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['name', 'kid', 'public_key', 'ip_liste', 'aktiv'];
    protected $useTimestamps = true;
}
