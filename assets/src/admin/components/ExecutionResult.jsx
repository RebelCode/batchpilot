import { Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { formatCount } from '../format';

const ExecutionResult = ( { execution, historyUrl } ) => {
	if ( ! execution ) {
		return null;
	}
	if ( execution.status === 'queued' ) {
		return (
			<div role="status">
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Operation queued. It will run in the background.',
						'batchpilot'
					) }{ ' ' }
					<a
						href={ `${ historyUrl }&operation=${ execution.operation_id }` }
					>
						{ __( 'View in history', 'batchpilot' ) }
					</a>
				</Notice>
			</div>
		);
	}
	const { processed = 0, succeeded = 0, failed = 0 } = execution.batch || {};
	return (
		<div role="status">
			<Notice
				status={ failed > 0 ? 'warning' : 'success' }
				isDismissible={ false }
			>
				{ sprintf(
					/* translators: 1: processed count, 2: succeeded count, 3: failed count */
					__(
						'%1$s processed · %2$s succeeded · %3$s failed',
						'batchpilot'
					),
					formatCount( processed ),
					formatCount( succeeded ),
					formatCount( failed )
				) }{ ' ' }
				<a
					href={ `${ historyUrl }&operation=${ execution.operation_id }` }
				>
					{ __( 'View in history', 'batchpilot' ) }
				</a>
			</Notice>
		</div>
	);
};

export default ExecutionResult;
