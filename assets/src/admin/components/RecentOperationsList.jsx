import { useEffect, useState } from '@wordpress/element';
import { Button, Spinner, Notice } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { normalizeError } from '../api';
import { formatCount, statusLabel, typeLabel } from '../format';

const UNDOABLE = [ 'delete', 'duplicate', 'edit' ];

const RecentOperationsList = ( { api } ) => {
	const [ ops, setOps ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	const reload = () =>
		api
			.listOperations( { limit: 5, offset: 0 } )
			.then( setOps )
			.catch( () => setOps( [] ) );

	useEffect( () => {
		reload();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const undo = async ( id ) => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( __( 'Undo this operation?', 'batchpilot' ) ) ) {
			return;
		}
		try {
			const r = await api.undoOperation( id );
			setNotice( {
				status: 'success',
				text: r.skipped
					? sprintf(
							/* translators: 1: number of items restored, 2: number of items skipped. */
							__(
								'Restored %1$s. Skipped %2$s that were edited after they were created.',
								'batchpilot'
							),
							formatCount( r.restored ),
							formatCount( r.skipped )
					  )
					: sprintf(
							/* translators: %s: number of items restored. */
							__( 'Restored %s', 'batchpilot' ),
							formatCount( r.restored )
					  ),
			} );
			reload();
		} catch ( err ) {
			setNotice( {
				status: 'error',
				text: normalizeError( err ).message,
			} );
		}
	};

	if ( ops === null ) {
		return <Spinner />;
	}

	return (
		<div>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			{ ops.length === 0 && (
				<p className="bp-empty">
					{ __( 'No operations yet.', 'batchpilot' ) }
				</p>
			) }
			{ ops.length > 0 && (
				<ul className="recent-operations">
					{ ops.map( ( op ) => (
						<li key={ op.id }>
							<span className="bp-chip bp-chip--accent bp-chip--label">
								{ typeLabel( op.type ) }
							</span>
							<span className="bp-chip bp-chip--label">
								{ op.target_label || op.target }
							</span>
							<time
								dateTime={ op.created_at }
								title={ op.created_at_label || op.created_at }
							>
								{ sprintf(
									/* translators: %s: number of items */
									_n(
										'%s item',
										'%s items',
										op.affected_count,
										'batchpilot'
									),
									formatCount( op.affected_count )
								) }
								{ ' · ' }
								{ statusLabel( op.status ) }
							</time>
							{ ( op.undoable ?? UNDOABLE.includes( op.type ) ) &&
								op.status === 'completed' && (
									<Button
										variant="secondary"
										onClick={ () => undo( op.id ) }
										style={ { marginLeft: 'auto' } }
									>
										{ __( 'Undo', 'batchpilot' ) }
									</Button>
								) }
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
};

export default RecentOperationsList;
