import { __ } from '@wordpress/i18n';

export const formatCount = ( n ) => {
	try {
		return new Intl.NumberFormat().format( n );
	} catch ( e ) {
		return String( n );
	}
};

const TYPES = {
	delete: __( 'Delete', 'batchpilot' ),
	duplicate: __( 'Duplicate', 'batchpilot' ),
	edit: __( 'Bulk edit', 'batchpilot' ),
	rewrite: __( 'Rewrite', 'batchpilot' ),
	republish: __( 'Republish', 'batchpilot' ),
};

const STATUSES = {
	completed: __( 'Completed', 'batchpilot' ),
	running: __( 'Running', 'batchpilot' ),
	failed: __( 'Failed', 'batchpilot' ),
	queued: __( 'Queued', 'batchpilot' ),
	pending: __( 'Pending', 'batchpilot' ),
	undone: __( 'Undone', 'batchpilot' ),
};

export const typeLabel = ( type ) => TYPES[ type ] || type;

export const statusLabel = ( status ) => STATUSES[ status ] || status;
