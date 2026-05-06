<?php

declare(strict_types=1);

if (function_exists('ini_set')) {
    @ini_set('default_charset', 'UTF-8');
}

if (function_exists('mb_internal_encoding')) {
    @mb_internal_encoding('UTF-8');
}

if (function_exists('mb_http_output')) {
    @mb_http_output('UTF-8');
}

require_once __DIR__ . '/Support/helpers.php';
require_once __DIR__ . '/Services/MachineService.php';
require_once __DIR__ . '/Services/MachineRepository.php';

// Instancias: el repositorio apunta al state.json de la instancia actual.
$simulatorInstanceId = simulator_instance_id();
$repository = new MachineRepository(simulator_instance_state_file($simulatorInstanceId));
