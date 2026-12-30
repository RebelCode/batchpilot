import { useEffect, useState } from '@wordpress/element';
import { Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { formatCount } from '../format';

const StatsCard = ( { api } ) => {
	const [ week, setWeek ] = useState( null );
	const [ schedules, setSchedules ] = useState( null );

	useEffect( () => {
		api.fetchStats()
			.then( setWeek )
			.catch( () => setWeek( { operations: 0, items: 0 } ) );
		if ( api.listSchedules ) {
			api.listSchedules()
				.then( ( res ) => setSchedules( res.schedules || [] ) )
				.catch( () => setSchedules( null ) );
		}
	}, [ api ] );

	if ( week === null ) {
		return <Spinner />;
	}

	const parseTs = ( s ) => {
		if ( ! s ) {
			return NaN;
		}
		const hasTz = /[zZ]|[+-]\d{2}:?\d{2}$/.test( s );
		return Date.parse( hasTz ? s : s + 'Z' );
	};

	const activeSchedules = ( schedules || [] ).filter( ( s ) => s.enabled );
	const nextRun = activeSchedules
		.map( ( s ) => parseTs( s.next_run_at ) )
		.filter( ( t ) => ! Number.isNaN( t ) )
		.sort( ( a, b ) => a - b )[ 0 ];

	return (
		<div className="bp-metrics">
			<div className="bp-metric">
				<p className="bp-metric__label">
					{ __( 'Operations', 'batchpilot' ) }
				</p>
				<p
					className="bp-metric__value"
					data-testid="stats-ops-this-week"
				>
					{ formatCount( week.operations ) }
				</p>
			</div>
			<div className="bp-metric">
				<p className="bp-metric__label">
					{ __( 'Items affected', 'batchpilot' ) }
				</p>
				<p
					className="bp-metric__value"
					data-testid="stats-items-affected"
				>
					{ formatCount( week.items ) }
				</p>
			</div>
			{ schedules !== null && (
				<>
					<div className="bp-metric">
						<p className="bp-metric__label">
							{ __( 'Active schedules', 'batchpilot' ) }
						</p>
						<p
							className="bp-metric__value"
							data-testid="stats-active-schedules"
						>
							{ formatCount( activeSchedules.length ) }
						</p>
					</div>
					<div className="bp-metric">
						<p className="bp-metric__label">
							{ __( 'Next scheduled run', 'batchpilot' ) }
						</p>
						<p
							className="bp-metric__value bp-metric__value--muted"
							data-testid="stats-next-run"
						>
							{ nextRun === undefined
								? __( 'None', 'batchpilot' )
								: new Date( nextRun ).toLocaleString() }
						</p>
					</div>
				</>
			) }
		</div>
	);
};

export default StatsCard;
