import { render, screen } from '@testing-library/react';
import OperationParamsForm from '../components/OperationParamsForm';
import { BuilderContext } from '../state/builderContext';

describe( 'taxonomy parameter', () => {
	it( 'offers only the taxonomies of the selected target', () => {
		const catalog = {
			vocab: {
				taxonomies: [
					{
						slug: 'category',
						label: 'Categories',
						object_types: [ 'post' ],
					},
					{
						slug: 'link_category',
						label: 'Link Categories',
						object_types: [ 'link' ],
					},
				],
			},
		};
		render(
			<BuilderContext.Provider
				value={ { catalog, state: { target: 'post' } } }
			>
				<OperationParamsForm
					schema={ {
						type: 'object',
						properties: { add_terms: { widget: 'taxonomy_terms' } },
					} }
					value={ {} }
					onChange={ () => {} }
				/>
			</BuilderContext.Provider>
		);
		expect(
			screen.getByRole( 'option', { name: 'Categories (category)' } )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'option', { name: /link categories/i } )
		).toBeNull();
	} );
} );
