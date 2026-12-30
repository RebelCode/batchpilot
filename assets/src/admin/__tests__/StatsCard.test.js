import { render, screen, waitFor } from '@testing-library/react';
import StatsCard from '../components/StatsCard';

describe( 'StatsCard', () => {
	it( 'shows the weekly totals counted by the server, formatted', async () => {
		const api = {
			fetchStats: jest
				.fn()
				.mockResolvedValue( { operations: 506, items: 1014085 } ),
		};
		render( <StatsCard api={ api } /> );
		await waitFor( () =>
			expect(
				screen.getByTestId( 'stats-ops-this-week' )
			).toHaveTextContent( '506' )
		);
		expect(
			screen.getByTestId( 'stats-items-affected' )
		).toHaveTextContent( '1,014,085' );
	} );

	it( 'shows schedule tiles with zero and none when Pro has no schedules', async () => {
		const api = {
			fetchStats: jest
				.fn()
				.mockResolvedValue( { operations: 0, items: 0 } ),
			listSchedules: jest.fn().mockResolvedValue( { schedules: [] } ),
		};
		render( <StatsCard api={ api } /> );
		await waitFor( () =>
			expect(
				screen.getByTestId( 'stats-active-schedules' )
			).toHaveTextContent( '0' )
		);
		expect( screen.getByTestId( 'stats-next-run' ) ).toHaveTextContent(
			'None'
		);
	} );

	it( 'counts enabled schedules only', async () => {
		const api = {
			fetchStats: jest
				.fn()
				.mockResolvedValue( { operations: 0, items: 0 } ),
			listSchedules: jest.fn().mockResolvedValue( {
				schedules: [
					{ enabled: true, next_run_at: '2030-01-01 00:00:00' },
					{ enabled: false, next_run_at: '2029-01-01 00:00:00' },
				],
			} ),
		};
		render( <StatsCard api={ api } /> );
		await waitFor( () =>
			expect(
				screen.getByTestId( 'stats-active-schedules' )
			).toHaveTextContent( '1' )
		);
		expect( screen.getByTestId( 'stats-next-run' ).textContent ).toContain(
			'2030'
		);
	} );

	it( 'hides schedule tiles when the schedules endpoint is unavailable', async () => {
		const api = {
			fetchStats: jest
				.fn()
				.mockResolvedValue( { operations: 0, items: 0 } ),
			listSchedules: jest
				.fn()
				.mockRejectedValue( { code: 'rest_no_route' } ),
		};
		render( <StatsCard api={ api } /> );
		await screen.findByTestId( 'stats-ops-this-week' );
		await waitFor( () => expect( api.listSchedules ).toHaveBeenCalled() );
		expect( screen.queryByText( 'N/A' ) ).toBeNull();
		expect( screen.queryByTestId( 'stats-active-schedules' ) ).toBeNull();
	} );
} );
