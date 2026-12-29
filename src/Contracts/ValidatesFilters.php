<?php
namespace BatchPilot\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BatchPilot\Errors\BatchPilotError;

interface ValidatesFilters {

	public function validate_filters( QueryArgs $args ): ?BatchPilotError;
}
