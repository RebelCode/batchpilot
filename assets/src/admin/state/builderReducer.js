export const initialState = {
	target: null,
	operation: null,
	filters: [],
	params: {},
	preview: null,
	previewing: false,
	previewError: null,
	execution: null,
	executing: false,
};

const newId = () => Math.random().toString( 36 ).slice( 2, 10 );

// What the last run reported no longer applies once an input changes.
const stale = { preview: null, previewError: null, execution: null };

export const reducer = ( state, action ) => {
	switch ( action.type ) {
		case 'SET_TARGET':
			return { ...initialState, target: action.target };
		case 'SET_OPERATION':
			return {
				...state,
				operation: action.operation,
				params: {},
				...stale,
			};
		case 'ADD_FILTER':
			return {
				...state,
				filters: [
					...state.filters,
					{
						id: newId(),
						key: action.key || null,
						value: null,
					},
				],
				...stale,
			};
		case 'UPDATE_FILTER':
			return {
				...state,
				filters: state.filters.map( ( f ) =>
					f.id === action.id ? { ...f, ...action.patch } : f
				),
				...stale,
			};
		case 'REMOVE_FILTER':
			return {
				...state,
				filters: state.filters.filter( ( f ) => f.id !== action.id ),
				...stale,
			};
		case 'SET_FILTERS':
			return { ...state, filters: action.filters, ...stale };
		case 'SET_PARAMS':
			return { ...state, params: action.params, ...stale };
		case 'SET_PREVIEWING':
			return {
				...state,
				previewing: action.value,
				previewError: action.value ? null : state.previewError,
			};
		case 'SET_PREVIEW':
			return {
				...state,
				preview: action.preview,
				previewing: false,
				previewError: null,
			};
		case 'SET_PREVIEW_ERROR':
			return {
				...state,
				previewError: action.error,
				previewing: false,
			};
		case 'SET_EXECUTING':
			return {
				...state,
				executing: action.value,
				previewError: action.value ? null : state.previewError,
			};
		case 'SET_EXECUTION':
			return {
				...state,
				execution: action.execution,
				executing: false,
			};
		case 'RESET':
			return { ...initialState };
		default:
			return state;
	}
};
