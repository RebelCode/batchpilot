import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import FilterRow from '../components/FilterRow';

const defs = [
	{ key: 'ids', label: 'Specific IDs', type: 'ids', schema: {} },
	{ key: 'taxonomy', label: 'Taxonomy term', type: 'taxonomy', schema: {} },
];

const type = async ( key, field, text ) => {
	const onChange = jest.fn();
	render(
		<FilterRow
			row={ { id: '1', key, value: null } }
			defs={ defs }
			onChange={ onChange }
			onRemove={ () => {} }
		/>
	);
	await userEvent.type(
		screen.getByRole( 'textbox', { name: field } ),
		text
	);
	return onChange.mock.calls.at( -1 )[ 0 ].value;
};

describe( 'FilterRow input the server has to judge', () => {
	it( 'passes mistyped IDs on instead of dropping them', async () => {
		expect( await type( 'ids', 'Specific IDs', '#1328, 12, abc' ) ).toEqual(
			[ '#1328', 12, 'abc' ]
		);
	} );

	it( 'does not truncate two IDs typed without a comma', async () => {
		expect( await type( 'ids', 'Specific IDs', '1328 1329' ) ).toEqual( [
			'1328 1329',
		] );
	} );

	it( 'passes a term name on instead of dropping it', async () => {
		expect(
			( await type( 'taxonomy', 'Term IDs', 'News' ) ).term_ids
		).toEqual( [ 'News' ] );
	} );
} );
