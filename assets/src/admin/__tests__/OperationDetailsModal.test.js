import { render, screen } from '@testing-library/react';
import OperationDetailsModal from '../components/OperationDetailsModal';

describe( 'OperationDetailsModal', () => {
	it( 'renders filters and params as labels and lists affected IDs', () => {
		render(
			<OperationDetailsModal
				operation={ {
					id: 1,
					filters: { status: 'draft' },
					params: { permanent: false },
					affected_ids: [ 10, 11, 12 ],
				} }
				onClose={ () => {} }
			/>
		);
		expect( screen.getByText( 'Status' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Draft' ) ).toBeInTheDocument();
		expect( screen.getByText( /10, 11, 12/ ) ).toBeInTheDocument();
	} );

	it( 'summarises a long list of IDs', () => {
		render(
			<OperationDetailsModal
				operation={ {
					affected_ids: Array.from( { length: 1284 }, ( _, i ) => i ),
				} }
				onClose={ () => {} }
			/>
		);
		expect( screen.getByText( /19 and 1,264 more$/ ) ).toBeInTheDocument();
	} );
} );
