<?php

namespace App\Enums;

/**
 * Origen de una fila de historial de precios.
 */
enum SnapshotSource: string
{
    /** Guardada por la tarea programada cmc:snapshot. */
    case Snapshot = 'snapshot';

    /** Precargada desde quotes/historical al agregar la moneda. */
    case Backfill = 'backfill';
}
