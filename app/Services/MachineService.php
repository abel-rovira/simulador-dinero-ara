<?php

declare(strict_types=1);

final class MachineService
{
    private const COIN_DENOMINATIONS = [1, 2, 5, 10, 20, 50, 100, 200];
    private const BILL_DENOMINATIONS = [500, 1000, 2000, 5000, 10000, 20000, 50000];
    private const ISSUE_MESSAGES = [
        'not_available' => 'La maquina no esta disponible y no responde al heartbeat.',
        'coin_hopper_broken' => 'El hopper de monedas esta roto.',
        'coin_acceptor_jammed' => 'El monedero esta atascado.',
        'bill_acceptor_broken' => 'El billetero esta roto.',
        'bill_acceptor_jammed' => 'El billetero esta atascado.',
    ];

    public static function defaultState(): array
    {
        $inventory = [];

        foreach (self::allDenominations() as $denomination) {
            $inventory[(string) $denomination] = self::defaultCount($denomination);
        }

        $stacker = [];

        foreach (self::allDenominations() as $denomination) {
            $stacker[(string) $denomination] = 0;
        }

        return [
            'machine' => [
                'mode' => 'idle',
                'issue_code' => null,
                'issue_message' => null,
                'updated_at' => nowIso(),
            ],
            'inventory' => $inventory,
            'stacker' => $stacker,
            'active_transaction' => null,
            'last_transaction' => null,
            'active_refill' => null,
            'last_refill' => null,
            'last_reset_at' => null,
        ];
    }

    public static function normalizeState(array $state): array
    {
        $default = self::defaultState();

        $state['machine'] = array_merge($default['machine'], $state['machine'] ?? []);
        $state['inventory'] = self::sanitizeCounts($state['inventory'] ?? [], self::allDenominations(), static function (int $denomination): int {
            return self::defaultCount($denomination);
        });
        $state['stacker'] = self::sanitizeCounts($state['stacker'] ?? [], self::allDenominations());
        $state['active_transaction'] = $state['active_transaction'] ?? null;
        $state['last_transaction'] = $state['last_transaction'] ?? null;
        $state['active_refill'] = $state['active_refill'] ?? null;
        $state['last_refill'] = $state['last_refill'] ?? null;
        $state['last_reset_at'] = $state['last_reset_at'] ?? null;

        return $state;
    }

    public static function dashboard(array $state): array
    {
        return [
            'success' => true,
            'heartbeat' => self::buildHeartbeatData($state),
            'transaction' => self::buildTransactionPayload($state),
            'refill' => self::buildRefillPayload($state),
            'inventory' => self::buildInventoryPayload($state),
            'config' => self::buildConfigPayload(),
        ];
    }

    public static function heartbeat(array $state): array
    {
        return [
            'success' => true,
            'heartbeat' => self::buildHeartbeatData($state),
        ];
    }

    public static function inventory(array $state): array
    {
        return [
            'success' => true,
            'inventory' => self::buildInventoryPayload($state),
        ];
    }

    public static function transactionStatus(array $state): array
    {
        return [
            'success' => true,
            'transaction' => self::buildTransactionPayload($state),
        ];
    }

    public static function refillStatus(array $state): array
    {
        return [
            'success' => true,
            'refill' => self::buildRefillPayload($state),
        ];
    }

    public static function startTransaction(array $state, int $amountCents, ?string $transactionId = null): array
    {
        if ($amountCents <= 0) {
            return self::errorResult($state, 'El importe debe ser mayor que cero.', 422);
        }

        $normalizedTransactionId = $transactionId !== null ? trim($transactionId) : '';
        if ($normalizedTransactionId !== '' && !self::isValidTransactionId($normalizedTransactionId)) {
            return self::errorResult(
                $state,
                'transaction_id solo puede contener letras, numeros, punto, guion, guion bajo o dos puntos y un maximo de 80 caracteres.',
                422
            );
        }

        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'La maquina ya esta en uso.', 409, [
                'heartbeat' => self::buildHeartbeatData($state),
            ]);
        }

        if ($state['machine']['issue_code'] !== null) {
            return self::errorResult(
                $state,
                'La maquina no puede iniciar cobros porque tiene una incidencia activa.',
                409,
                ['heartbeat' => self::buildHeartbeatData($state)]
            );
        }

        $createdAt = nowIso();
        $createdAtMs = self::currentEpochMs();

        $state['active_transaction'] = [
            'id' => $normalizedTransactionId !== '' ? $normalizedTransactionId : uniqid('txn_', true),
            'status' => 'waiting_payment',
            'requested_amount' => $amountCents,
            'inserted_amount' => 0,
            'remaining_amount' => $amountCents,
            'change_due' => 0,
            'change_given' => [],
            'returned_denominations' => [],
            'insertions' => self::emptyCounts(),
            'events' => [],
            'message' => 'Esperando insercion de efectivo.',
            'created_at' => $createdAt,
            'created_at_ms' => $createdAtMs,
            'completed_at' => null,
            'completed_at_ms' => null,
            'change_return_started_at' => null,
            'change_return_started_ms' => null,
            'change_return_completed_at' => null,
            'change_return_completed_ms' => null,
            'change_return_elapsed_ms' => null,
        ];
        $state['machine']['mode'] = 'busy';
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Cobro iniciado. La maquina queda ocupada hasta completar el pago.',
            'transaction' => self::buildTransactionPayload($state),
            'heartbeat' => self::buildHeartbeatData($state),
        ], 201);
    }

    public static function startRefill(array $state): array
    {
        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'La maquina ya esta en uso.', 409);
        }

        if ($state['machine']['issue_code'] !== null) {
            return self::errorResult(
                $state,
                'La maquina no puede entrar en rellenado porque tiene una incidencia activa.',
                409,
                ['heartbeat' => self::buildHeartbeatData($state)]
            );
        }

        $state['active_refill'] = [
            'id' => uniqid('refill_', true),
            'status' => 'open',
            'inserted_amount' => 0,
            'insertions' => self::emptyCounts(),
            'message' => 'Rellenado abierto. La maquina acepta efectivo.',
            'created_at' => nowIso(),
            'completed_at' => null,
        ];
        $state['machine']['mode'] = 'refill';
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Rellenado iniciado.',
            'refill' => self::buildRefillPayload($state),
            'heartbeat' => self::buildHeartbeatData($state),
        ], 201);
    }

    public static function finalizeRefill(array $state): array
    {
        if ($state['active_refill'] === null) {
            return self::errorResult($state, 'No hay ningun rellenado activo.', 409);
        }

        $refill = $state['active_refill'];
        $refill['status'] = 'completed';
        $refill['message'] = 'Rellenado finalizado correctamente.';
        $refill['completed_at'] = nowIso();

        $state['last_refill'] = $refill;
        $state['active_refill'] = null;
        $state['machine']['mode'] = 'idle';
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Rellenado finalizado.',
            'refill' => self::buildRefillPayload($state),
            'heartbeat' => self::buildHeartbeatData($state),
        ]);
    }

    public static function cancelTransaction(array $state): array
    {
        if ($state['active_transaction'] === null) {
            return self::errorResult($state, 'No hay ningun cobro activo.', 409);
        }

        $transaction = $state['active_transaction'];
        $returnedPlan = [];
        $returnedTotal = 0;
        $returnStartedAt = nowIso();
        $returnStartedAtMs = self::currentEpochMs();

        $transaction['change_return_started_at'] = $returnStartedAt;
        $transaction['change_return_started_ms'] = $returnStartedAtMs;

        foreach (($transaction['insertions'] ?? []) as $key => $count) {
            if (!is_numeric($key)) {
                continue;
            }

            $denomination = (string) ((int) $key);
            if (!array_key_exists($denomination, $state['inventory'])) {
                continue;
            }

            $state['inventory'][$denomination] = max(
                0,
                (int) $state['inventory'][$denomination] - (int) $count
            );

            if ((int) $count > 0) {
                $returnedPlan[$denomination] = (int) $count;
                $returnedTotal += ((int) $denomination) * (int) $count;
                $transaction = self::appendCashEvent(
                    $transaction,
                    'returned',
                    (int) $denomination,
                    (int) $count,
                    ((int) $denomination) * (int) $count,
                    (int) ($transaction['inserted_amount'] ?? 0),
                    $returnedTotal
                );
            }
        }

        $completedAt = nowIso();
        $completedAtMs = self::currentEpochMs();
        $transaction['status'] = 'canceled';
        $transaction['change_due'] = 0;
        $transaction['change_given'] = [];
        $transaction['returned_denominations'] = $returnedPlan;
        $transaction['message'] = 'Cobro cancelado. El efectivo insertado se ha devuelto.';
        $transaction['completed_at'] = $completedAt;
        $transaction['completed_at_ms'] = $completedAtMs;
        $transaction['change_return_completed_at'] = $completedAt;
        $transaction['change_return_completed_ms'] = $completedAtMs;
        $transaction['change_return_elapsed_ms'] = max(0, $completedAtMs - $returnStartedAtMs);
        $transaction = self::appendCashEvent(
            $transaction,
            'cancelled',
            null,
            0,
            0,
            (int) ($transaction['inserted_amount'] ?? 0),
            $returnedTotal,
            $completedAt,
            $completedAtMs
        );

        $state['last_transaction'] = $transaction;
        $state['active_transaction'] = null;
        $state['machine']['mode'] = 'idle';
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Cobro cancelado correctamente.',
            'transaction' => self::buildTransactionPayload($state),
            'heartbeat' => self::buildHeartbeatData($state),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function resetMachine(array $state): array
    {
        $hadActiveTransaction = $state['active_transaction'] !== null;
        $hadActiveRefill = $state['active_refill'] !== null;
        $hadIssue = $state['machine']['issue_code'] !== null;

        $state['active_transaction'] = null;
        $state['active_refill'] = null;
        $state['machine']['issue_code'] = null;
        $state['machine']['issue_message'] = null;
        $state['machine']['mode'] = 'idle';
        $state['machine']['updated_at'] = nowIso();
        $state['last_reset_at'] = nowIso();

        $message = 'Simulador reiniciado conservando inventario y stacker.';
        if ($hadActiveTransaction || $hadActiveRefill) {
            $message .= ' Las operaciones activas se han cancelado.';
        }
        if ($hadIssue) {
            $message .= ' La incidencia activa se ha limpiado.';
        }

        return self::successResult($state, [
            'success' => true,
            'message' => $message,
            'heartbeat' => self::buildHeartbeatData($state),
            'transaction' => self::buildTransactionPayload($state),
            'refill' => self::buildRefillPayload($state),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function insertDenomination(array $state, int $denomination): array
    {
        if (!in_array($denomination, self::allDenominations(), true)) {
            return self::errorResult($state, 'Denominacion no soportada.', 422);
        }

        if ($state['machine']['issue_code'] !== null) {
            return self::errorResult(
                $state,
                'La maquina tiene una incidencia activa y no acepta efectivo.',
                409,
                ['heartbeat' => self::buildHeartbeatData($state)]
            );
        }

        if ($state['active_transaction'] !== null) {
            return self::insertIntoTransaction($state, $denomination);
        }

        if ($state['active_refill'] !== null) {
            return self::insertIntoRefill($state, $denomination);
        }

        return self::errorResult($state, 'No hay ninguna operacion activa para insertar efectivo.', 409);
    }

    public static function emptyFull(array $state): array
    {
        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'No se puede vaciar mientras la maquina esta en uso.', 409);
        }

        $removed = $state['inventory'];
        $removedStacker = $state['stacker'];

        foreach (self::allDenominations() as $denomination) {
            $state['inventory'][(string) $denomination] = 0;
        }

        foreach (self::allDenominations() as $denomination) {
            $state['stacker'][(string) $denomination] = 0;
        }

        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Inventario y stacker vaciados correctamente.',
            'removed' => self::countsToList($removed),
            'removed_from_stacker' => self::countsToList($removedStacker),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function emptyBills(array $state): array
    {
        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'No se puede vaciar mientras la maquina esta en uso.', 409);
        }

        $moved = [];

        foreach (self::BILL_DENOMINATIONS as $denomination) {
            $key = (string) $denomination;
            $count = (int) $state['inventory'][$key];
            $moved[$key] = $count;
            $state['stacker'][$key] = (int) $state['stacker'][$key] + $count;
            $state['inventory'][$key] = 0;
        }

        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Los billetes se han vaciado al stacker. Las monedas se conservan.',
            'moved_to_stacker' => self::countsToList($moved),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function emptyCoins(array $state): array
    {
        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'No se puede vaciar mientras la maquina esta en uso.', 409);
        }

        $moved = [];

        foreach (self::COIN_DENOMINATIONS as $denomination) {
            $key = (string) $denomination;
            $count = (int) $state['inventory'][$key];
            $moved[$key] = $count;
            $state['stacker'][$key] = (int) $state['stacker'][$key] + $count;
            $state['inventory'][$key] = 0;
        }

        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Las monedas se han vaciado al stacker.',
            'moved_to_stacker' => self::countsToList($moved),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function emptyWork(array $state, array $minimums): array
    {
        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'No se puede vaciar mientras la maquina esta en uso.', 409);
        }

        $normalizedMinimums = self::sanitizeSubmittedMinimums($minimums);
        $moved = [];

        foreach (self::allDenominations() as $denomination) {
            $key = (string) $denomination;
            $current = (int) $state['inventory'][$key];
            $minimum = $normalizedMinimums[$key] ?? 0;
            $countToMove = max(0, $current - $minimum);

            if ($countToMove <= 0) {
                continue;
            }

            $moved[$key] = $countToMove;
            $state['inventory'][$key] = $current - $countToMove;
            $state['stacker'][$key] = (int) $state['stacker'][$key] + $countToMove;
        }

        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Vaciado de trabajo realizado correctamente.',
            'moved_to_stacker' => self::countsToList($moved),
            'minimums' => $normalizedMinimums,
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function dispense(array $state, int $amountCents): array
    {
        if ($amountCents <= 0) {
            return self::errorResult($state, 'El importe a dispensar debe ser mayor que cero.', 422);
        }

        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return self::errorResult($state, 'No se puede dispensar mientras la maquina esta en uso.', 409);
        }

        if ($state['machine']['issue_code'] !== null) {
            return self::errorResult(
                $state,
                'La maquina no puede dispensar porque tiene una incidencia activa.',
                409,
                ['heartbeat' => self::buildHeartbeatData($state)]
            );
        }

        $plan = self::makeChangePlan($state['inventory'], $amountCents);

        if ($plan === null) {
            return self::errorResult(
                $state,
                'No hay combinacion exacta disponible para dispensar ese importe.',
                409,
                ['inventory' => self::buildInventoryPayload($state)]
            );
        }

        foreach ($plan as $key => $count) {
            $state['inventory'][(string) $key] = (int) $state['inventory'][(string) $key] - $count;
        }

        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Dispensado completado correctamente.',
            'dispensed_amount_cents' => $amountCents,
            'dispensed_amount_formatted' => formatMoney($amountCents),
            'dispensed' => self::countsToList($plan),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    public static function setIssue(array $state, ?string $issueCode): array
    {
        if ($issueCode === null || $issueCode === '' || $issueCode === 'ok') {
            $state['machine']['issue_code'] = null;
            $state['machine']['issue_message'] = null;
            $state['machine']['mode'] = self::resolveMachineMode($state);
            $state['machine']['updated_at'] = nowIso();

            return self::successResult($state, [
                'success' => true,
                'message' => 'Incidencia limpiada. La maquina queda operativa si no hay otra operacion activa.',
                'heartbeat' => self::buildHeartbeatData($state),
            ]);
        }

        if (!array_key_exists($issueCode, self::ISSUE_MESSAGES)) {
            return self::errorResult($state, 'Codigo de incidencia no soportado.', 422);
        }

        $state['machine']['issue_code'] = $issueCode;
        $state['machine']['issue_message'] = self::ISSUE_MESSAGES[$issueCode];
        $state['machine']['mode'] = $issueCode === 'not_available'
            ? 'offline'
            : self::resolveMachineMode($state);
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Incidencia aplicada correctamente.',
            'heartbeat' => self::buildHeartbeatData($state),
        ]);
    }

    private static function insertIntoTransaction(array $state, int $denomination): array
    {
        $transaction = $state['active_transaction'];
        $hypotheticalInventory = $state['inventory'];
        $key = (string) $denomination;

        $hypotheticalInventory[$key] = (int) ($hypotheticalInventory[$key] ?? 0) + 1;
        $newInserted = (int) $transaction['inserted_amount'] + $denomination;
        $target = (int) $transaction['requested_amount'];
        $changeDue = max(0, $newInserted - $target);
        $changePlan = [];

        if ($changeDue > 0) {
            $changePlan = self::makeChangePlan($hypotheticalInventory, $changeDue);

            if ($changePlan === null) {
                return self::errorResult(
                    $state,
                    'Con esa insercion no se puede devolver el cambio exacto con el inventario actual.',
                    409,
                    [
                        'transaction' => self::buildTransactionPayload($state),
                        'inventory' => self::buildInventoryPayload($state),
                    ]
                );
            }
        }

        $state['inventory'] = $hypotheticalInventory;
        $transaction['inserted_amount'] = $newInserted;
        $transaction['insertions'][$key] = (int) ($transaction['insertions'][$key] ?? 0) + 1;
        $transaction['remaining_amount'] = max(0, $target - $newInserted);
        $transaction['change_due'] = $changeDue;
        $transaction = self::appendCashEvent(
            $transaction,
            'inserted',
            $denomination,
            1,
            $denomination,
            $newInserted,
            self::countsTotal($transaction['returned_denominations'] ?? $transaction['change_given'] ?? [])
        );
        $transaction['message'] = $newInserted >= $target
            ? 'Importe alcanzado. Cerrando cobro.'
            : 'Efectivo insertado correctamente.';

        if ($newInserted >= $target) {
            $returnStartedAt = null;
            $returnStartedAtMs = null;
            $returnedTotal = 0;

            if ($changeDue > 0) {
                $returnStartedAt = nowIso();
                $returnStartedAtMs = self::currentEpochMs();
                $transaction['change_return_started_at'] = $returnStartedAt;
                $transaction['change_return_started_ms'] = $returnStartedAtMs;
            }

            foreach ($changePlan as $changeKey => $count) {
                $state['inventory'][(string) $changeKey] = (int) $state['inventory'][(string) $changeKey] - $count;
                $returnedTotal += ((int) $changeKey) * (int) $count;
                $transaction = self::appendCashEvent(
                    $transaction,
                    'returned',
                    (int) $changeKey,
                    (int) $count,
                    ((int) $changeKey) * (int) $count,
                    $newInserted,
                    $returnedTotal
                );
            }

            $completedAt = nowIso();
            $completedAtMs = self::currentEpochMs();
            $transaction['status'] = 'success';
            $transaction['change_given'] = $changePlan;
            $transaction['returned_denominations'] = $changePlan;
            $transaction['completed_at'] = $completedAt;
            $transaction['completed_at_ms'] = $completedAtMs;
            $transaction['change_return_completed_at'] = $changeDue > 0 ? $completedAt : null;
            $transaction['change_return_completed_ms'] = $changeDue > 0 ? $completedAtMs : null;
            $transaction['change_return_elapsed_ms'] = $changeDue > 0 && $returnStartedAtMs !== null
                ? max(0, $completedAtMs - $returnStartedAtMs)
                : 0;
            $transaction = self::appendCashEvent(
                $transaction,
                'completed',
                null,
                0,
                0,
                $newInserted,
                $returnedTotal,
                $completedAt,
                $completedAtMs
            );
            $transaction['message'] = $changeDue > 0
                ? 'Cobro completado con devolucion de cambio.'
                : 'Cobro completado sin cambio.';

            $state['last_transaction'] = $transaction;
            $state['active_transaction'] = null;
            $state['machine']['mode'] = 'idle';
            $state['machine']['updated_at'] = nowIso();

            return self::successResult($state, [
                'success' => true,
                'message' => $transaction['message'],
                'transaction' => self::buildTransactionPayload($state),
                'heartbeat' => self::buildHeartbeatData($state),
                'inventory' => self::buildInventoryPayload($state),
            ]);
        }

        $state['active_transaction'] = $transaction;
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Efectivo insertado. El cobro sigue abierto.',
            'transaction' => self::buildTransactionPayload($state),
            'heartbeat' => self::buildHeartbeatData($state),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    private static function insertIntoRefill(array $state, int $denomination): array
    {
        $refill = $state['active_refill'];
        $key = (string) $denomination;

        $state['inventory'][$key] = (int) ($state['inventory'][$key] ?? 0) + 1;
        $refill['inserted_amount'] = (int) $refill['inserted_amount'] + $denomination;
        $refill['insertions'][$key] = (int) ($refill['insertions'][$key] ?? 0) + 1;
        $refill['message'] = 'Efectivo aceptado en el rellenado.';

        $state['active_refill'] = $refill;
        $state['machine']['updated_at'] = nowIso();

        return self::successResult($state, [
            'success' => true,
            'message' => 'Efectivo insertado en rellenado.',
            'refill' => self::buildRefillPayload($state),
            'inventory' => self::buildInventoryPayload($state),
        ]);
    }

    private static function buildHeartbeatData(array $state): array
    {
        $issueCode = $state['machine']['issue_code'];
        $mode = (string) $state['machine']['mode'];

        if ($issueCode !== null) {
            return [
                'status' => 'error',
                'code' => $issueCode,
                'message' => $state['machine']['issue_message'] ?? self::ISSUE_MESSAGES[$issueCode] ?? 'Incidencia desconocida.',
                'machine_mode' => $mode,
                'available' => false,
                'updated_at' => $state['machine']['updated_at'],
            ];
        }

        if ($state['active_transaction'] !== null || $state['active_refill'] !== null) {
            return [
                'status' => 'warning',
                'code' => 'machine_in_use',
                'message' => 'La maquina esta en uso.',
                'machine_mode' => $mode,
                'available' => false,
                'updated_at' => $state['machine']['updated_at'],
            ];
        }

        return [
            'status' => 'ok',
            'code' => 'ok',
            'message' => 'La maquina esta operativa.',
            'machine_mode' => $mode,
            'available' => true,
            'updated_at' => $state['machine']['updated_at'],
        ];
    }

    private static function buildTransactionPayload(array $state): array
    {
        return [
            'active' => $state['active_transaction'] !== null,
            'current' => $state['active_transaction'] !== null
                ? self::decorateOperation($state['active_transaction'])
                : null,
            'last_completed' => $state['last_transaction'] !== null
                ? self::decorateOperation($state['last_transaction'])
                : null,
        ];
    }

    private static function buildRefillPayload(array $state): array
    {
        return [
            'active' => $state['active_refill'] !== null,
            'current' => $state['active_refill'] !== null
                ? self::decorateOperation($state['active_refill'])
                : null,
            'last_completed' => $state['last_refill'] !== null
                ? self::decorateOperation($state['last_refill'])
                : null,
        ];
    }

    private static function buildInventoryPayload(array $state): array
    {
        $inventoryRows = [];
        $coinsTotal = 0;
        $billsTotal = 0;

        foreach (self::allDenominations() as $denomination) {
            $count = (int) ($state['inventory'][(string) $denomination] ?? 0);
            $total = $count * $denomination;

            if (self::isBill($denomination)) {
                $billsTotal += $total;
            } else {
                $coinsTotal += $total;
            }

            $inventoryRows[] = self::denominationRow($denomination, $count);
        }

        $stackerRows = [];
        $stackerTotal = 0;

        foreach (self::allDenominations() as $denomination) {
            $count = (int) ($state['stacker'][(string) $denomination] ?? 0);
            $stackerRows[] = self::denominationRow($denomination, $count);
            $stackerTotal += $count * $denomination;
        }

        return [
            'rows' => $inventoryRows,
            'totals' => [
                'coins_cents' => $coinsTotal,
                'coins_formatted' => formatMoney($coinsTotal),
                'bills_cents' => $billsTotal,
                'bills_formatted' => formatMoney($billsTotal),
                'overall_cents' => $coinsTotal + $billsTotal,
                'overall_formatted' => formatMoney($coinsTotal + $billsTotal),
            ],
            'stacker' => [
                'rows' => $stackerRows,
                'total_cents' => $stackerTotal,
                'total_formatted' => formatMoney($stackerTotal),
            ],
        ];
    }

    private static function buildConfigPayload(): array
    {
        $coinButtons = [];
        $billButtons = [];

        foreach (self::COIN_DENOMINATIONS as $denomination) {
            $coinButtons[] = self::denominationDescriptor($denomination);
        }

        foreach (self::BILL_DENOMINATIONS as $denomination) {
            $billButtons[] = self::denominationDescriptor($denomination);
        }

        return [
            'coins' => $coinButtons,
            'bills' => $billButtons,
            'issues' => [
                ['code' => 'ok', 'label' => 'Sin incidencia'],
                ['code' => 'not_available', 'label' => 'No disponible'],
                ['code' => 'coin_hopper_broken', 'label' => 'Hopper monedas roto'],
                ['code' => 'coin_acceptor_jammed', 'label' => 'Monedero atascado'],
                ['code' => 'bill_acceptor_broken', 'label' => 'Billetero roto'],
                ['code' => 'bill_acceptor_jammed', 'label' => 'Billetero atascado'],
            ],
        ];
    }

    private static function decorateOperation(array $operation): array
    {
        $decorated = $operation;

        if (array_key_exists('requested_amount', $operation)) {
            $decorated['requested_amount_formatted'] = formatMoney((int) $operation['requested_amount']);
        }

        if (array_key_exists('inserted_amount', $operation)) {
            $decorated['inserted_amount_formatted'] = formatMoney((int) $operation['inserted_amount']);
        }

        if (array_key_exists('remaining_amount', $operation)) {
            $decorated['remaining_amount_formatted'] = formatMoney((int) $operation['remaining_amount']);
        }

        if (array_key_exists('change_due', $operation)) {
            $decorated['change_due_formatted'] = formatMoney((int) $operation['change_due']);
        }

        if (array_key_exists('insertions', $operation)) {
            $decorated['insertions'] = self::countsToList($operation['insertions']);
        }

        if (array_key_exists('change_given', $operation)) {
            $decorated['change_given'] = self::countsToList($operation['change_given']);
        }

        if (array_key_exists('requested_amount', $operation)) {
            $decorated['denominations'] = self::buildDenominationsPayload($operation);
            $decorated['ara_status_update'] = self::buildAraStatusUpdate($operation);
            unset(
                $decorated['created_at_ms'],
                $decorated['completed_at_ms'],
                $decorated['change_return_started_ms'],
                $decorated['change_return_completed_ms']
            );
        }

        return $decorated;
    }

    private static function buildAraStatusUpdate(array $operation): array
    {
        return [
            'transaction_id' => (string) ($operation['id'] ?? ''),
            'state' => self::restApiStateFromOperation($operation),
            'target_amount' => (int) ($operation['requested_amount'] ?? 0),
            'amount_paid' => (int) ($operation['inserted_amount'] ?? 0),
            'denominations' => self::buildDenominationsPayload($operation),
        ];
    }

    private static function buildDenominationsPayload(array $operation): array
    {
        $inserted = self::nonZeroCounts($operation['insertions'] ?? []);
        $returned = self::nonZeroCounts($operation['returned_denominations'] ?? $operation['change_given'] ?? []);
        $completedAt = isset($operation['completed_at']) && is_string($operation['completed_at']) && $operation['completed_at'] !== ''
            ? $operation['completed_at']
            : null;

        return [
            'target_amount' => (int) ($operation['requested_amount'] ?? 0),
            'amount_paid' => (int) ($operation['inserted_amount'] ?? 0),
            'amount_inserted' => (int) ($operation['inserted_amount'] ?? 0),
            'inserted' => $inserted,
            'returned' => $returned,
            'change_returned_amount' => self::countsTotal($returned),
            'events' => self::normalizeEvents($operation['events'] ?? []),
            'started_at' => $operation['created_at'] ?? null,
            'completed_at' => $completedAt,
            'duration_ms' => $completedAt !== null ? self::operationElapsedMs($operation, $completedAt, self::nullableInt($operation['completed_at_ms'] ?? null)) : null,
            'change_return_started_at' => $operation['change_return_started_at'] ?? null,
            'change_return_completed_at' => $operation['change_return_completed_at'] ?? null,
            'change_return_elapsed_ms' => self::nullableInt($operation['change_return_elapsed_ms'] ?? null),
        ];
    }

    private static function appendCashEvent(
        array $operation,
        string $type,
        ?int $denomination,
        int $quantity,
        int $amountCents,
        int $totalInserted,
        ?int $totalReturned = null,
        ?string $at = null,
        ?int $atMs = null
    ): array {
        $at = $at ?? nowIso();
        $atMs = $atMs ?? self::currentEpochMs();
        $operation['events'] = self::normalizeEvents($operation['events'] ?? []);
        $operation['events'][] = [
            'type' => $type,
            'denomination' => $denomination,
            'quantity' => $quantity,
            'amount' => $amountCents,
            'total_inserted' => $totalInserted,
            'total_returned' => $totalReturned,
            'elapsed_ms' => self::operationElapsedMs($operation, $at, $atMs),
            'at' => $at,
        ];

        return $operation;
    }

    private static function restApiStateFromOperation(array $operation): string
    {
        $status = strtolower((string) ($operation['status'] ?? ''));

        return match ($status) {
            'success' => 'PAID',
            'canceled', 'cancelled' => 'CANCELLED',
            'error' => 'ERROR',
            default => 'PENDING',
        };
    }

    private static function successResult(array $state, array $payload, int $status = 200): array
    {
        return [
            'state' => $state,
            'payload' => $payload,
            'status' => $status,
            'persist' => true,
        ];
    }

    private static function errorResult(array $state, string $message, int $status = 400, array $extra = []): array
    {
        return [
            'state' => $state,
            'payload' => array_merge([
                'success' => false,
                'message' => $message,
            ], $extra),
            'status' => $status,
            'persist' => false,
        ];
    }

    private static function makeChangePlan(array $inventory, int $amount): ?array
    {
        $remaining = $amount;
        $plan = [];
        $denominations = array_reverse(self::allDenominations());

        foreach ($denominations as $denomination) {
            $key = (string) $denomination;
            $available = (int) ($inventory[$key] ?? 0);

            if ($available <= 0 || $remaining < $denomination) {
                continue;
            }

            $needed = intdiv($remaining, $denomination);
            $used = min($needed, $available);

            if ($used <= 0) {
                continue;
            }

            $plan[$key] = $used;
            $remaining -= $used * $denomination;
        }

        return $remaining === 0 ? $plan : null;
    }

    private static function countsToList(array $counts): array
    {
        $rows = [];

        foreach (self::allDenominations() as $denomination) {
            $key = (string) $denomination;
            $count = (int) ($counts[$key] ?? 0);

            if ($count === 0) {
                continue;
            }

            $rows[] = self::denominationRow($denomination, $count);
        }

        return $rows;
    }

    private static function nonZeroCounts(array $counts): array
    {
        $normalized = [];

        foreach (self::allDenominations() as $denomination) {
            $key = (string) $denomination;
            $count = (int) ($counts[$key] ?? $counts[$denomination] ?? 0);

            if ($count > 0) {
                $normalized[$key] = $count;
            }
        }

        return $normalized;
    }

    private static function countsTotal(array $counts): int
    {
        $total = 0;

        foreach ($counts as $key => $count) {
            if (!is_numeric($key)) {
                continue;
            }

            $total += ((int) $key) * max(0, (int) $count);
        }

        return $total;
    }

    private static function normalizeEvents(array $events): array
    {
        $normalized = [];

        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            $denomination = $event['denomination'] ?? null;
            $normalized[] = [
                'type' => (string) ($event['type'] ?? 'inserted'),
                'denomination' => $denomination === null ? null : (int) $denomination,
                'quantity' => max(0, (int) ($event['quantity'] ?? 1)),
                'amount' => max(0, (int) ($event['amount'] ?? 0)),
                'total_inserted' => max(0, (int) ($event['total_inserted'] ?? 0)),
                'total_returned' => array_key_exists('total_returned', $event) && $event['total_returned'] !== null
                    ? max(0, (int) $event['total_returned'])
                    : null,
                'elapsed_ms' => self::nullableInt($event['elapsed_ms'] ?? null),
                'at' => isset($event['at']) ? (string) $event['at'] : null,
            ];
        }

        return $normalized;
    }

    private static function operationElapsedMs(array $operation, ?string $at = null, ?int $atMs = null): ?int
    {
        $startedAtMs = self::nullableInt($operation['created_at_ms'] ?? null)
            ?? self::timestampToMs($operation['created_at'] ?? null);

        if ($startedAtMs === null) {
            return null;
        }

        $endedAtMs = $atMs ?? self::timestampToMs($at) ?? self::currentEpochMs();

        return $endedAtMs >= $startedAtMs ? $endedAtMs - $startedAtMs : null;
    }

    private static function timestampToMs(mixed $value): ?int
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return (int) round((float) $value);
        }

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : $timestamp * 1000;
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return (int) round((float) $value);
        }

        return null;
    }

    private static function currentEpochMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private static function isValidTransactionId(string $transactionId): bool
    {
        return strlen($transactionId) <= 80 && preg_match('/^[A-Za-z0-9._:-]+$/', $transactionId) === 1;
    }

    private static function sanitizeSubmittedMinimums(array $minimums): array
    {
        $normalized = [];

        foreach (self::allDenominations() as $denomination) {
            $key = (string) $denomination;
            $value = $minimums[$key] ?? $minimums[$denomination] ?? 0;
            $normalized[$key] = max(0, (int) $value);
        }

        return $normalized;
    }

    private static function denominationRow(int $denomination, int $count, ?string $forcedType = null): array
    {
        $type = $forcedType ?? (self::isBill($denomination) ? 'bill' : 'coin');

        return [
            'denomination' => $denomination,
            'denomination_cents' => $denomination,
            'label' => self::formatDenomination($denomination),
            'type' => $type,
            'count' => $count,
            'total_cents' => $count * $denomination,
            'total_formatted' => formatMoney($count * $denomination),
        ];
    }

    private static function denominationDescriptor(int $denomination): array
    {
        return [
            'denomination' => $denomination,
            'denomination_cents' => $denomination,
            'label' => self::formatDenomination($denomination),
            'type' => self::isBill($denomination) ? 'bill' : 'coin',
        ];
    }

    private static function formatDenomination(int $denomination): string
    {
        if ($denomination < 100) {
            return $denomination . ' c';
        }

        $value = $denomination / 100;
        $formatted = fmod($value, 1.0) === 0.0
            ? number_format($value, 0, ',', '.')
            : number_format($value, 2, ',', '.');

        return $formatted . ' EUR';
    }

    private static function isBill(int $denomination): bool
    {
        return in_array($denomination, self::BILL_DENOMINATIONS, true);
    }

    private static function defaultCount(int $denomination): int
    {
        return self::isBill($denomination) ? 8 : 20;
    }

    private static function emptyCounts(): array
    {
        $counts = [];

        foreach (self::allDenominations() as $denomination) {
            $counts[(string) $denomination] = 0;
        }

        return $counts;
    }

    private static function sanitizeCounts(array $counts, array $denominations, ?callable $defaultFactory = null): array
    {
        $normalized = [];

        foreach ($denominations as $denomination) {
            $key = (string) $denomination;
            if (array_key_exists($key, $counts)) {
                $normalized[$key] = max(0, (int) $counts[$key]);
                continue;
            }

            $normalized[$key] = $defaultFactory !== null
                ? max(0, (int) $defaultFactory($denomination))
                : 0;
        }

        return $normalized;
    }

    private static function allDenominations(): array
    {
        return array_merge(self::COIN_DENOMINATIONS, self::BILL_DENOMINATIONS);
    }

    public static function shouldRejectApiRequest(array $state, string $requestPath): bool
    {
        if (($state['machine']['issue_code'] ?? null) !== 'not_available') {
            return false;
        }

        return !in_array($requestPath, ['/api/dashboard', '/api/admin/issue', '/api/reset'], true);
    }

    public static function unavailablePayload(array $state): array
    {
        return [
            'success' => false,
            'code' => 'not_available',
            'message' => $state['machine']['issue_message'] ?? self::ISSUE_MESSAGES['not_available'],
            'heartbeat' => self::buildHeartbeatData($state),
        ];
    }

    private static function resolveMachineMode(array $state): string
    {
        if ($state['active_refill'] !== null) {
            return 'refill';
        }

        if ($state['active_transaction'] !== null) {
            return 'busy';
        }

        return 'idle';
    }
}
