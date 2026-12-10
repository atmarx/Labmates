/**
 * WordPress's own build, plus two entries: the person's screen in the
 * dashboard, which shares the roster's form (src/person-screen), and the
 * People list's download and dialog (src/people-list).
 */
const config = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

const add = ( one ) => ( {
	...one,
	entry: async () => ( {
		...( typeof one.entry === 'function' ? await one.entry() : one.entry ),
		'person-screen/index': path.resolve(
			__dirname,
			'src/person-screen/index.js'
		),
		'people-list/index': path.resolve(
			__dirname,
			'src/people-list/index.js'
		),
	} ),
} );

module.exports = Array.isArray( config )
	? [ add( config[ 0 ] ), ...config.slice( 1 ) ]
	: add( config );
