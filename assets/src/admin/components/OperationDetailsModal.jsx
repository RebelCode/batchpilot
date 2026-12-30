import { Modal, Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { formatCount } from '../format';

const SHOWN_IDS = 20;

const LABELS = {
	ids: __( 'Specific IDs', 'batchpilot' ),
	post_type: __( 'Post type', 'batchpilot' ),
	status: __( 'Status', 'batchpilot' ),
	author: __( 'Author', 'batchpilot' ),
	modified_before: __( 'Modified before', 'batchpilot' ),
	modified_after: __( 'Modified after', 'batchpilot' ),
	published_before: __( 'Published before', 'batchpilot' ),
	published_after: __( 'Published after', 'batchpilot' ),
	taxonomy: __( 'Taxonomy', 'batchpilot' ),
	term_ids: __( 'Term IDs', 'batchpilot' ),
	has_comments: __( 'Has comments', 'batchpilot' ),
	has_featured_image: __( 'Has featured image', 'batchpilot' ),
	post_parent: __( 'Post parent', 'batchpilot' ),
	has_children: __( 'Has children', 'batchpilot' ),
	search: __( 'Title or content contains', 'batchpilot' ),
	meta: __( 'Custom field', 'batchpilot' ),
};

const label = ( key ) =>
	LABELS[ key ] ||
	key.replace( /_/g, ' ' ).replace( /^\w/, ( c ) => c.toUpperCase() );

const idList = ( ids ) => {
	const shown = ids.slice( 0, SHOWN_IDS ).join( ', ' );
	return ids.length > SHOWN_IDS
		? sprintf(
				/* translators: 1: first few IDs, 2: how many more there are */
				__( '%1$s and %2$s more', 'batchpilot' ),
				shown,
				formatCount( ids.length - SHOWN_IDS )
		  )
		: shown;
};

const POST_STATUSES = {
	publish: __( 'Published', 'batchpilot' ),
	draft: __( 'Draft', 'batchpilot' ),
	pending: __( 'Pending', 'batchpilot' ),
	private: __( 'Private', 'batchpilot' ),
	future: __( 'Scheduled', 'batchpilot' ),
	trash: __( 'Trash', 'batchpilot' ),
};

const format = ( value, key ) => {
	if ( key === 'status' || key === 'target_status' ) {
		return []
			.concat( value )
			.map( ( v ) => POST_STATUSES[ v ] || v )
			.join( ', ' );
	}
	if ( Array.isArray( value ) ) {
		return idList( value );
	}
	if ( typeof value === 'boolean' ) {
		return value ? __( 'Yes', 'batchpilot' ) : __( 'No', 'batchpilot' );
	}
	if ( value && typeof value === 'object' ) {
		return Object.entries( value )
			.map( ( [ k, v ] ) => `${ label( k ) }: ${ format( v, k ) }` )
			.join( '; ' );
	}
	return String( value );
};

const Values = ( { values } ) => {
	const entries = Object.entries( values || {} ).filter(
		( [ key ] ) => ! key.startsWith( '__' )
	);
	if ( entries.length === 0 ) {
		return <p>{ __( 'None', 'batchpilot' ) }</p>;
	}
	return (
		<dl>
			{ entries.map( ( [ key, value ] ) => (
				<div key={ key }>
					<dt>{ label( key ) }</dt>
					<dd>{ format( value, key ) }</dd>
				</div>
			) ) }
		</dl>
	);
};

const OperationDetailsModal = ( { operation, onClose } ) => {
	const ids = operation.affected_ids || [];
	return (
		<Modal
			title={ __( 'Operation details', 'batchpilot' ) }
			onRequestClose={ onClose }
			shouldCloseOnClickOutside={ true }
			className="bp-details"
		>
			<h3>{ __( 'Filters', 'batchpilot' ) }</h3>
			<Values values={ operation.filters } />
			<h3>{ __( 'Parameters', 'batchpilot' ) }</h3>
			<Values values={ operation.params } />
			<h3>
				{ sprintf(
					/* translators: %s: number of affected items */
					__( 'Affected IDs (%s)', 'batchpilot' ),
					formatCount( ids.length )
				) }
			</h3>
			<p>{ idList( ids ) }</p>
			<Button variant="primary" onClick={ onClose }>
				{ __( 'Close', 'batchpilot' ) }
			</Button>
		</Modal>
	);
};

export default OperationDetailsModal;
