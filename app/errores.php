<?php
/**
 * Error de regla de negocio: su mensaje se muestra tal cual al usuario.
 * Equivale a los raise_application_error(-20xxx, '...') del PL/SQL original.
 * Cualquier otra excepción (PDOException, etc.) es un fallo técnico: se registra
 * y se muestra un mensaje genérico.
 */
class ReglaNegocio extends Exception {}

function exigir(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new ReglaNegocio($mensaje);
    }
}
