<?php
/**
 * Catálogo modular de cosméticos.
 *
 * Un cosmético es una entrada con:
 *   slot: deck | effect | slam | emote
 *   value: lo que entiende el cliente para dibujarlo
 *   unlock: condición gratis (wins / streak) o null
 *   requires_account: el invitado lo ve, pero no lo puede equipar
 *   premium: se compra/otorga a futuro; no se desbloquea por logros
 *
 * Los logros se calculan SIEMPRE en el servidor a partir de partidas online.
 */

function cosmetics_catalog(): array {
    static $cat = null;
    if ($cat !== null) return $cat;
    $cat = [
        'deck_clasico' => [
            'slot' => 'deck', 'name' => 'Clásico', 'tier' => 0, 'value' => 'clasico',
            'unlock' => null, 'requires_account' => false,
        ],
        'deck_pampa' => [
            'slot' => 'deck', 'name' => 'Pampa', 'tier' => 0, 'value' => 'pampa',
            'unlock' => null, 'requires_account' => false,
        ],
        'deck_noche' => [
            'slot' => 'deck', 'name' => 'Noche', 'tier' => 0, 'value' => 'noche',
            'unlock' => null, 'requires_account' => false,
        ],
        'deck_fuego' => [
            'slot' => 'deck', 'name' => 'Fuego', 'tier' => 0, 'value' => 'fuego',
            'unlock' => ['streak' => 3], 'requires_account' => true,
        ],
        'deck_oro' => [
            'slot' => 'deck', 'name' => 'Oro', 'tier' => 2, 'value' => 'oro',
            'unlock' => null, 'requires_account' => true, 'premium' => true, 'price' => 1000,
        ],

        'effect_none' => [
            'slot' => 'effect', 'name' => 'Sin efecto', 'tier' => 0, 'value' => 'none',
            'unlock' => null, 'requires_account' => false,
        ],
        'effect_halo' => [
            'slot' => 'effect', 'name' => 'Halo', 'tier' => 0, 'value' => 'halo',
            'unlock' => ['wins' => 3], 'requires_account' => false,
        ],
        'effect_rayo' => [
            'slot' => 'effect', 'name' => 'Rayo', 'tier' => 2, 'value' => 'rayo',
            'unlock' => null, 'requires_account' => true, 'premium' => true, 'price' => 800,
        ],

        'slam_basic' => [
            'slot' => 'slam', 'name' => 'Golpe de mesa', 'tier' => 0, 'value' => 'basic',
            'unlock' => null, 'requires_account' => false,
        ],
        'slam_fuego' => [
            'slot' => 'slam', 'name' => 'Mesa en llamas', 'tier' => 2, 'value' => 'fuego',
            'unlock' => null, 'requires_account' => true, 'premium' => true, 'price' => 1200,
        ],

        'emote_nudge' => [
            'slot' => 'emote', 'name' => 'Apurar', 'tier' => 0, 'value' => 'nudge',
            'unlock' => null, 'requires_account' => false,
        ],
        'emote_gold' => [
            'slot' => 'emote', 'name' => 'Apurar dorado', 'tier' => 2, 'value' => 'gold',
            'unlock' => null, 'requires_account' => true, 'premium' => true, 'price' => 600,
        ],
    ];
    return $cat;
}

function cosmetics_defaults(): array {
    return [
        'deck' => 'deck_clasico',
        'effect' => 'effect_none',
        'slam' => 'slam_basic',
        'emote' => 'emote_nudge',
    ];
}

function cosmetics_default_values(): array {
    return ['deck' => 'clasico', 'effect' => 'none', 'slam' => 'basic', 'emote' => 'nudge'];
}

function cosmetics_find(string $id): ?array {
    $cat = cosmetics_catalog();
    return $cat[$id] ?? null;
}

function cosmetics_player_owned(array $p): array {
    $raw = json_decode((string)($p['owned'] ?? '[]'), true);
    return is_array($raw) ? array_values(array_filter($raw, 'is_string')) : [];
}

function cosmetics_progress(array $p, ?array $unlock): array {
    if (empty($unlock)) return ['current' => 0, 'target' => 0];
    if (isset($unlock['wins'])) {
        return ['current' => (int)($p['wins'] ?? 0), 'target' => (int)$unlock['wins']];
    }
    if (isset($unlock['streak'])) {
        return ['current' => (int)($p['best_streak'] ?? 0), 'target' => (int)$unlock['streak']];
    }
    return ['current' => 0, 'target' => 0];
}

function cosmetics_unlocked(array $p, array $c): bool {
    if (empty($c['unlock'])) return true;
    $pr = cosmetics_progress($p, $c['unlock']);
    return $pr['target'] > 0 && $pr['current'] >= $pr['target'];
}

function cosmetics_unlock_text(array $c): string {
    if (empty($c['unlock'])) return '';
    if (isset($c['unlock']['wins'])) return 'Ganá ' . (int)$c['unlock']['wins'] . ' partidas online';
    if (isset($c['unlock']['streak'])) return 'Ganá ' . (int)$c['unlock']['streak'] . ' al hilo';
    return '';
}

/** Estado completo del catálogo para un jugador. */
function cosmetics_status(array $p): array {
    $ownedList = cosmetics_player_owned($p);
    $eq = cosmetics_equipped_ids($p);
    $isUser = ($p['kind'] ?? 'guest') === 'user';
    $out = [];
    foreach (cosmetics_catalog() as $id => $c) {
        $unlocked = cosmetics_unlocked($p, $c);
        $owned = !empty($c['premium'])
            ? in_array($id, $ownedList, true)
            : $unlocked;
        $usable = $owned && (empty($c['requires_account']) || $isUser);
        $reason = null;
        if (!$owned) $reason = !empty($c['premium']) ? 'premium' : 'unlock';
        elseif (!$usable) $reason = 'account';
        $out[] = [
            'id' => $id,
            'slot' => $c['slot'],
            'name' => $c['name'],
            'tier' => (int)($c['tier'] ?? 0),
            'value' => $c['value'],
            'requires_account' => !empty($c['requires_account']),
            'premium' => !empty($c['premium']),
            'price' => (int)($c['price'] ?? 0),
            'unlocked' => $unlocked,
            'owned' => $owned,
            'usable' => $usable,
            'equipped' => ($eq[$c['slot']] ?? '') === $id,
            'progress' => cosmetics_progress($p, $c['unlock'] ?? null),
            'unlock_text' => cosmetics_unlock_text($c),
            'locked_reason' => $reason,
        ];
    }
    return $out;
}

/** IDs equipados, con fallback a los defaults si algo dejó de ser válido. */
function cosmetics_equipped_ids(array $p): array {
    $defs = cosmetics_defaults();
    $raw = json_decode((string)($p['equipped'] ?? '[]'), true);
    if (!is_array($raw)) $raw = [];
    $isUser = ($p['kind'] ?? 'guest') === 'user';
    $ownedList = cosmetics_player_owned($p);
    $out = [];

    foreach ($defs as $slot => $defaultId) {
        $id = (string)($raw[$slot] ?? $defaultId);
        if ($slot === 'deck' && preg_match('/^u:[a-z0-9-]{1,40}$/', $id)) {
            $out[$slot] = $id;
            continue;
        }
        $c = cosmetics_find($id);
        if (!$c || $c['slot'] !== $slot) {
            $out[$slot] = $defaultId;
            continue;
        }
        $owned = !empty($c['premium'])
            ? in_array($id, $ownedList, true)
            : cosmetics_unlocked($p, $c);
        $usable = $owned && (empty($c['requires_account']) || $isUser);
        $out[$slot] = $usable ? $id : $defaultId;
    }
    return $out;
}

/** Valores que entiende el cliente/juego (clasico, halo, basic, nudge...). */
function cosmetics_equipped_values(array $p): array {
    $ids = cosmetics_equipped_ids($p);
    $out = [];
    foreach ($ids as $slot => $id) {
        if ($slot === 'deck' && preg_match('/^u:[a-z0-9-]{1,40}$/', $id)) {
            $out[$slot] = $id;
            continue;
        }
        $c = cosmetics_find($id);
        $out[$slot] = $c ? $c['value'] : ($slot === 'deck' ? 'clasico' : 'none');
    }
    return $out;
}

/** ¿Puede equipar este item? Devuelve [bool, mensaje]. */
function cosmetics_can_equip(array $p, string $slot, string $id): array {
    if (!in_array($slot, ['deck', 'effect', 'slam', 'emote'], true)) {
        return [false, 'Ranura de cosmético inválida'];
    }
    if ($slot === 'deck' && preg_match('/^u:[a-z0-9-]{1,40}$/', $id)) {
        if (!cosmetics_custom_deck_exists($id)) return [false, 'Ese mazo no está disponible'];
        return [true, null];
    }
    $c = cosmetics_find($id);
    if (!$c || $c['slot'] !== $slot) return [false, 'Cosmético inválido'];

    $status = null;
    foreach (cosmetics_status($p) as $item) {
        if ($item['id'] === $id) { $status = $item; break; }
    }
    if (!$status || !$status['owned']) {
        return [false, !empty($c['premium']) ? 'Este cosmético todavía no está disponible' : 'Todavía no desbloqueaste este cosmético'];
    }
    if (!$status['usable']) {
        return [false, 'Creá tu cuenta para usar este cosmético'];
    }
    return [true, null];
}

function cosmetics_custom_deck_exists(string $id): bool {
    if (!preg_match('/^u:([a-z0-9-]{1,40})$/', $id, $m)) return false;
    require_once __DIR__ . '/skins.php';
    foreach (skins_public() as $s) {
        if ($s['id'] === $m[1]) return true;
    }
    return false;
}
