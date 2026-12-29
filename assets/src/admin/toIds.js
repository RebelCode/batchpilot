// Keeps whatever isn't a plain number as typed, so the server can reject it by name.
export const toId = ( text ) =>
	/^\d+$/.test( text ) ? Number( text ) : text;

export const toIds = ( raw ) =>
	raw
		.split( ',' )
		.map( ( s ) => s.trim() )
		.filter( Boolean )
		.map( toId );
