import { useState } from '@wordpress/element';
import { Button, Notice } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatCount } from '../format';

const labelFor = ( operation, count ) => {
	switch ( operation ) {
		case 'delete':
			return sprintf(
				/* translators: %s: number of items */
				_n( 'Delete %s item', 'Delete %s items', count, 'batchpilot' ),
				formatCount( count )
			);
		case 'duplicate':
			return sprintf(
				/* translators: %s: number of items */
				_n(
					'Duplicate %s item',
					'Duplicate %s items',
					count,
					'batchpilot'
				),
				formatCount( count )
			);
		case 'edit':
			return sprintf(
				/* translators: %s: number of items */
				_n(
					'Bulk-edit %s item',
					'Bulk-edit %s items',
					count,
					'batchpilot'
				),
				formatCount( count )
			);
		default:
			return sprintf(
				/* translators: %s: number of items */
				_n( 'Run on %s item', 'Run on %s items', count, 'batchpilot' ),
				formatCount( count )
			);
	}
};

// Threshold above which we demand an extra confirmation even when filters exist.
const LARGE_THRESHOLD = 100;

const ExecuteButton = ( {
	preview,
	operation,
	onExecute,
	executing,
	queued = false,
	hasFilters = true,
	destructive = operation === 'delete',
} ) => {
	const [ confirmed, setConfirmed ] = useState( false );
	const disabled =
		! preview ||
		! preview.preview_token ||
		! preview.count ||
		executing ||
		queued;
	const isDestructive = destructive;
	const count = preview ? preview.count : 0;
	const unfiltered = ! hasFilters && count > 0;
	const large = count >= LARGE_THRESHOLD;
	const needsConfirm = isDestructive && ( unfiltered || large );
	const verb = operation === 'delete' ? 'delete' : 'change';
	const canRun = ! disabled && ( ! needsConfirm || confirmed );
	const onClick = () => {
		if (
			isDestructive &&
			! needsConfirm &&
			// eslint-disable-next-line no-alert
			! window.confirm(
				sprintf(
					/* translators: %s: number of items */
					_n(
						'Run this destructive action on %s item?',
						'Run this destructive action on %s items?',
						count,
						'batchpilot'
					),
					formatCount( count )
				)
			)
		) {
			return;
		}
		onExecute();
	};

	const label = preview
		? labelFor( operation, count )
		: __( 'Preview first', 'batchpilot' );

	return (
		<div className="bp-execute">
			{ unfiltered && (
				<Notice
					status="warning"
					isDismissible={ false }
					className="bp-execute__notice"
				>
					{ __(
						'No filters added, so this will match every item of this target. Add filters to narrow the set.',
						'batchpilot'
					) }
				</Notice>
			) }
			{ needsConfirm && ! unfiltered && (
				<Notice
					status="warning"
					isDismissible={ false }
					className="bp-execute__notice"
				>
					{ verb === 'delete'
						? sprintf(
								/* translators: %s: number of items */
								_n(
									'You are about to delete %s item. Double-check the preview above.',
									'You are about to delete %s items. Double-check the preview above.',
									count,
									'batchpilot'
								),
								formatCount( count )
						  )
						: sprintf(
								/* translators: %s: number of items */
								_n(
									'You are about to change %s item. Double-check the preview above.',
									'You are about to change %s items. Double-check the preview above.',
									count,
									'batchpilot'
								),
								formatCount( count )
						  ) }
				</Notice>
			) }
			{ needsConfirm && (
				<label
					className="bp-execute__confirm"
					htmlFor="bp-execute__confirm-input"
				>
					<input
						id="bp-execute__confirm-input"
						type="checkbox"
						checked={ confirmed }
						onChange={ ( e ) => setConfirmed( e.target.checked ) }
					/>
					<span>
						{ __(
							'I understand, proceed with this destructive action.',
							'batchpilot'
						) }
					</span>
				</label>
			) }
			<Button
				variant="primary"
				isBusy={ executing }
				isDestructive={ isDestructive }
				disabled={ ! canRun }
				onClick={ onClick }
				className="bp-execute__button"
			>
				{ label }
			</Button>
		</div>
	);
};

export default ExecuteButton;
