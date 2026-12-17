<?php

namespace App\Services\WhatsApp;

use WallaceMartinss\FilamentEvolution\Exceptions\EvolutionApiException;

/** Evolution could not send (a dead session, for example), although it answered like for a wrong number: a 400. */
final class EvolutionFault extends EvolutionApiException {}
