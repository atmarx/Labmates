/**
 * Planning a move (design §3): which saves it takes, and which saves undo
 * it.  Pure functions over what the drawing says, so they are easy to
 * check by reading.
 *
 * People are ordered by menu_order, then by name.  Order numbers are
 * spaced GAP apart, so a move normally writes one person: the one who
 * moves, with a number between their new neighbours.  Only when there is
 * no whole number between them is the section spaced out again, 1×GAP,
 * 2×GAP…, in the order it is in now; the move is then written last.
 *
 * Spacing out may take more than one batch, and batches are not all or
 * nothing.  So its writes are put in an order that keeps the section in its
 * present order after any of them: those whose number goes up from the
 * last backwards, then those whose number goes down from the first onwards.
 * If it stops part-way, nobody is out of place, and the move has not
 * happened yet.  (A number going up never passes a later person's: that
 * one has already gone up, or will go down, and so was above it already;
 * the same holds the other way round.)
 */
import { personPath } from './api';

// The spacing between order numbers.  The import spaces the people it
// brings in the same way (LABMATES_ORDER_GAP, includes/import.php).
export const GAP = 1024;

/**
 * The writes that space a section out, in a safe order.
 *
 * @param {Array<{id:number, order:number}>} rows The section as it is now, in order.
 * @return {{saves: Array<{path:string, body:Object}>, spaced: Map<number, number>}} Writes, and every new number.
 */
export function spaceOut( rows ) {
	const spaced = new Map();
	const up = [];
	const down = [];
	rows.forEach( ( { id, order }, at ) => {
		const next = ( at + 1 ) * GAP;
		spaced.set( id, next );
		if ( next > order ) {
			up.push( { id, next } );
		} else if ( next < order ) {
			down.push( { id, next } );
		}
	} );
	const saves = [ ...up.reverse(), ...down ].map( ( { id, next } ) => ( {
		path: personPath( id ),
		body: { menu_order: next },
	} ) );
	return { saves, spaced };
}

/**
 * A whole number strictly between two neighbours' numbers, or null.  No
 * neighbour before means the start (nobody goes below 0); none after means
 * the end, a GAP on.
 *
 * @param {number|null} before The number before, if any.
 * @param {number|null} after  The number after, if any.
 * @return {number|null} The number.
 */
export function between( before, after ) {
	if ( after === null ) {
		return ( before === null ? 0 : before ) + GAP;
	}
	const low = before === null ? -1 : before;
	if ( after - low < 2 ) {
		return null;
	}
	return before === null && after - GAP >= 0
		? after - GAP
		: Math.floor( ( low + after ) / 2 );
}

/**
 * @param {import('./drawing').Section[]} sections The drawn sections.
 * @param {import('./drawing').Person[]}  people   The drawn people.
 * @param {number}                        id       Who moves.
 * @param {number}                        term     Into which section.
 * @param {number}                        index    To which place in it, counted without them.
 * @return {{saves: Array<{path:string, body:Object}>, undo: Array<{path:string, body:Object}>}|null} Null when nothing would change.
 */
export function planMove( sections, people, id, term, index ) {
	const target = sections.find( ( section ) => section.term === term );
	const mover = people.find( ( person ) => person.id === id );
	if ( ! target || ! mover || ! term ) {
		return null;
	}
	const numberOf = ( other ) =>
		people.find( ( person ) => person.id === other ).order;
	const others = target.people.filter( ( other ) => other !== id );
	const place = Math.max( 0, Math.min( index, others.length ) );
	const wanted = [ ...others ];
	wanted.splice( place, 0, id );
	if ( mover.term === term && wanted.join() === target.people.join() ) {
		return null;
	}

	// The section as it stands, spaced out first if the move finds no room.
	let saves = [];
	let numbers = new Map( target.people.map( ( p ) => [ p, numberOf( p ) ] ) );
	const room = () =>
		between(
			place > 0 ? numbers.get( others[ place - 1 ] ) : null,
			place < others.length ? numbers.get( others[ place ] ) : null
		);
	let to = room();
	if ( to === null ) {
		const spaced = spaceOut(
			target.people.map( ( p ) => ( { id: p, order: numbers.get( p ) } ) )
		);
		saves = spaced.saves;
		numbers = spaced.spaced;
		to = room();
	}

	const body = { menu_order: to };
	const back = {
		// Back where they were: their old number, or, if their own section
		// was spaced out under them, their place in it now.
		menu_order: numbers.has( id ) ? numbers.get( id ) : mover.order,
	};
	if ( mover.term !== term ) {
		body.labmates_section = [ term ];
		if ( mover.term ) {
			back.labmates_section = [ mover.term ];
		}
	}
	// Last, so a spacing out that stops part-way has not moved anyone yet.
	saves = [ ...saves, { path: personPath( id ), body } ];
	return { saves, undo: [ { path: personPath( id ), body: back } ] };
}

/**
 * The number for someone added at the end of a section: a GAP after the
 * last.
 *
 * @param {number[]} numbers The section's numbers.
 * @return {number} The number.
 */
export const atEnd = ( numbers ) =>
	numbers.length ? Math.max( ...numbers ) + GAP : GAP;

/**
 * Where a person stands in their section, for Move earlier and Move later.
 *
 * @param {import('./drawing').Section[]} sections The drawn sections.
 * @param {import('./drawing').Person}    person   Who.
 * @return {{section: import('./drawing').Section|undefined, at: number}} Their section and place.
 */
export function placeOf( sections, person ) {
	const section = sections.find( ( { term } ) => term === person.term );
	return { section, at: section ? section.people.indexOf( person.id ) : -1 };
}
