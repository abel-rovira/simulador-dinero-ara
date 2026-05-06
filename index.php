<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

$requestPath = simulator_request_path();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if (str_starts_with($requestPath, '/api/')) {
    $input = getJsonInput();

    try {
        $currentState = $repository->read()['payload'];

        if (MachineService::shouldRejectApiRequest($currentState, $requestPath)) {
            jsonResponse(MachineService::unavailablePayload($currentState), 503);
            return;
        }

        switch ([$method, $requestPath]) {
            case ['GET', '/api/dashboard']:
                $result = $repository->read();
                jsonResponse(MachineService::dashboard($result['payload']), $result['status']);
                return;

            case ['GET', '/api/heartbeat']:
                $result = $repository->read();
                jsonResponse(MachineService::heartbeat($result['payload']), $result['status']);
                return;

            case ['GET', '/api/inventory']:
                $result = $repository->read();
                jsonResponse(MachineService::inventory($result['payload']), $result['status']);
                return;

            case ['GET', '/api/transaction']:
                $result = $repository->read();
                jsonResponse(MachineService::transactionStatus($result['payload']), $result['status']);
                return;

            case ['POST', '/api/transaction']:
                $amountCents = normalizeAmountToCents($input['amount'] ?? null);
                $transactionId = isset($input['transaction_id']) ? (string) $input['transaction_id'] : null;

                if ($amountCents === null) {
                    jsonResponse([
                        'success' => false,
                        'message' => 'Debes enviar amount en centimos. Ejemplo: 11260.',
                    ], 422);
                    return;
                }

                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::startTransaction($state, $amountCents, $transactionId)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/transaction/cancel']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::cancelTransaction($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['GET', '/api/refill']:
                $result = $repository->read();
                jsonResponse(MachineService::refillStatus($result['payload']), $result['status']);
                return;

            case ['POST', '/api/refill/start']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::startRefill($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/refill/finalize']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::finalizeRefill($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/sim/insert']:
                $denomination = isset($input['denomination']) ? (int) $input['denomination'] : 0;
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::insertDenomination($state, $denomination)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/empty/full']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::emptyFull($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/reset']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::resetMachine($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/empty/bills']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::emptyBills($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/empty/coins']:
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::emptyCoins($state)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/empty/work']:
                $minimums = isset($input['minimums']) && is_array($input['minimums'])
                    ? $input['minimums']
                    : [];
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::emptyWork($state, $minimums)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/dispense']:
                $amountCents = normalizeAmountToCents($input['amount'] ?? null);

                if ($amountCents === null) {
                    jsonResponse([
                        'success' => false,
                        'message' => 'Debes enviar amount en centimos. Ejemplo: 11260.',
                    ], 422);
                    return;
                }

                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::dispense($state, $amountCents)
                );
                jsonResponse($result['payload'], $result['status']);
                return;

            case ['POST', '/api/admin/issue']:
                $issueCode = isset($input['issue_code']) ? (string) $input['issue_code'] : null;
                $result = $repository->mutate(
                    static fn(array $state): array => MachineService::setIssue($state, $issueCode)
                );
                jsonResponse($result['payload'], $result['status']);
                return;
        }
    } catch (Throwable $exception) {
        jsonResponse([
            'success' => false,
            'message' => 'Error interno del simulador.',
            'detail' => $exception->getMessage(),
        ], 500);
        return;
    }

    jsonResponse([
        'success' => false,
        'message' => 'Ruta no encontrada.',
    ], 404);
    return;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Content-Type: text/html; charset=UTF-8');

$pageTitle = 'Simulador ARA de Efectivo';
$baseUrl = simulator_base_url();
$instanceId = $simulatorInstanceId ?? simulator_instance_id();
$stylesUrl = simulator_asset_url('styles.css');
$scriptUrl = simulator_asset_url('app.js');

require __DIR__ . '/Views/dashboard.php';
