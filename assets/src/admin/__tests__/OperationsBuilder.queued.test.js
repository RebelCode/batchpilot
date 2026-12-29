import { render, screen, waitFor, act } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import OperationsBuilder from '../pages/OperationsBuilder';

beforeAll( () => {
	global.window.batchPilotAdmin = {
		namespace: 'batchpilot/v1',
		restUrl: 'x',
		nonce: 'n',
		capabilities: {},
		pages: { history: 'h' },
	};
} );

const catalog = {
	targets: [
		{
			slug: 'post',
			label: 'Posts',
			filters: [],
			supported_operations: [ 'delete' ],
		},
	],
	operations: [
		{
			slug: 'delete',
			label: 'Delete',
			params_schema: {},
			destructive: true,
		},
	],
	presets: [],
};

const makeApi = ( execute ) => ( {
	fetchCatalog: jest.fn().mockResolvedValue( catalog ),
	preview: jest.fn().mockResolvedValue( {
		count: 500,
		preview_token: 't',
		display_rows: [],
	} ),
	execute,
} );

const settle = () =>
	act( () => new Promise( ( resolve ) => setTimeout( resolve, 450 ) ) );

const run = async ( api ) => {
	window.history.replaceState( {}, '', '/?target=post&operation=delete' );
	render( <OperationsBuilder api={ api } /> );
	const button = await screen.findByRole( 'button', {
		name: 'Delete 500 items',
	} );
	await userEvent.click( screen.getByRole( 'checkbox' ) );
	await userEvent.click( button );
	await waitFor( () => expect( api.execute ).toHaveBeenCalledTimes( 1 ) );
	await settle();
	return button;
};

describe( 'OperationsBuilder after queuing', () => {
	it( 'keeps the button disabled once the operation is queued', async () => {
		const api = makeApi(
			jest.fn().mockResolvedValue( { status: 'queued', operation_id: 7 } )
		);
		const button = await run( api );

		expect(
			screen.getByRole( 'link', { name: 'View in history' } )
		).toBeTruthy();
		expect( button ).toBeDisabled();
	} );

	it( 'shows why the server refused to run', async () => {
		const api = makeApi(
			jest.fn().mockRejectedValue( {
				code: 'bp.execute.already_queued',
				message: 'This operation is already queued.',
			} )
		);
		await run( api );

		expect(
			screen.getAllByText( 'This operation is already queued.' ).length
		).toBeGreaterThan( 0 );
	} );
} );
