import { render, waitFor } from '@testing-library/react';
import OperationsBuilder from '../pages/OperationsBuilder';

beforeAll( () => {
	global.window.batchPilotAdmin = {
		namespace: 'batchpilot/v1',
		restUrl: 'x',
		nonce: 'n',
		pages: { history: 'h' },
	};
} );

describe( 'OperationsBuilder post-list links', () => {
	// wp-admin rewrites filters[ids][] in the address bar to filters[ids][0] on load.
	it( 'keeps the selected IDs once wp-admin has indexed them', async () => {
		const api = {
			fetchCatalog: jest.fn().mockResolvedValue( {
				targets: [
					{
						slug: 'post',
						label: 'Posts',
						filters: [ { key: 'ids', label: 'IDs', type: 'ids' } ],
						supported_operations: [ 'delete' ],
					},
				],
				operations: [
					{ slug: 'delete', label: 'Delete', params_schema: {} },
				],
				presets: [],
			} ),
			preview: jest.fn().mockResolvedValue( { count: 2 } ),
		};
		window.history.replaceState(
			{},
			'',
			'/?target=post&operation=delete&filters%5Bids%5D%5B0%5D=10&filters%5Bids%5D%5B1%5D=11'
		);
		render( <OperationsBuilder api={ api } /> );

		await waitFor( () => expect( api.preview ).toHaveBeenCalled() );
		expect( api.preview.mock.calls.at( -1 )[ 0 ].filters ).toEqual( {
			ids: [ 10, 11 ],
		} );
	} );
} );
