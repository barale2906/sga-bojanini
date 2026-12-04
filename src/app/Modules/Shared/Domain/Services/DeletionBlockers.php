<?php

declare(strict_types=1);

namespace App\Modules\Shared\Domain\Services;

/** Arma el mensaje que explica por qué algo en uso no se puede eliminar. */
class DeletionBlockers
{
    /**
     * @param string                  $subject Qué se intenta eliminar, con artículo ("el almacén").
     * @param string                  $cause   Cómo se enlaza con los motivos ("tiene").
     * @param array<int, string|null> $reasons Motivos; los `null` se ignoran.
     * @param string|null             $advice  Qué hacer en lugar de eliminar.
     *
     * @throws \DomainException si queda algún motivo
     */
    public static function assertNone(string $subject, string $cause, array $reasons, ?string $advice = null): void
    {
        $reasons = array_values(array_filter($reasons));

        if ($reasons === []) {
            return;
        }

        $last = array_pop($reasons);
        $list = $reasons === [] ? $last : implode(', ', $reasons)." y {$last}";

        $message = "No se puede eliminar {$subject} porque {$cause} {$list}.";

        throw new \DomainException($advice === null ? $message : "{$message} {$advice}");
    }

    /** "1 producto" / "3 productos", o `null` si no hay ninguno. */
    public static function counted(int $total, string $singular, string $plural): ?string
    {
        return match (true) {
            $total === 0 => null,
            $total === 1 => "1 {$singular}",
            default => "{$total} {$plural}",
        };
    }

    public static function openOrders(int $total): ?string
    {
        return self::counted($total, 'orden de compra o gasto sin terminar', 'órdenes de compra o gasto sin terminar');
    }
}
