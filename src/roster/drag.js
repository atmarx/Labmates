/**
 * Dragging a person (design §3), with pointer events rather than the
 * browser's drag and drop: the block editor listens for drag and drop on
 * its canvas to move blocks and take files, and a person dragged that way
 * would be offered to it.  Pointer events stay ours, work the same inside
 * the editor's iframe, and need no library.
 *
 * A press that does not move is a click, and opens the person (SPEC §5:
 * "Edit by clicking a person").
 */
import { useEffect, useRef } from '@wordpress/element';

const THRESHOLD = 6;

/**
 * Where a drop at a point would put the person: a section and a place in
 * it, counted without the person being dragged.  A target is a line
 * between people, or a whole empty section.
 *
 * @param {Document}                      document The canvas's document.
 * @param {number}                        x        Client x.
 * @param {number}                        y        Client y.
 * @param {number}                        id       Who is dragged.
 * @param {import('./drawing').Section[]} sections The drawn sections.
 * @return {{term:number, index:number, element:Element, after:boolean}|null} The target.
 */
function dropAt( document, x, y, id, sections ) {
	const under = document.elementFromPoint( x, y );
	const sectionElement = under && under.closest( 'section' );
	const section = sections.find(
		( candidate ) => candidate.element === sectionElement && candidate.term
	);
	if ( ! section ) {
		return null;
	}
	const others = section.people.filter( ( other ) => other !== id );
	const items = others.map( ( other ) =>
		section.list.querySelector( `[data-labmates-id="${ other }"]` )
	);
	if ( ! items.length ) {
		return {
			term: section.term,
			index: 0,
			element: section.list,
			after: true,
		};
	}
	// The nearest person; before or after them by the side the pointer is
	// on.  Rows of cards read left to right, a list top to bottom.
	let best = null;
	items.forEach( ( item, index ) => {
		const box = item.getBoundingClientRect();
		const cx = box.left + box.width / 2;
		const cy = box.top + box.height / 2;
		const distance = Math.hypot( x - cx, y - cy );
		if ( ! best || distance < best.distance ) {
			const sideways = box.width < section.list.clientWidth * 0.6;
			const after = sideways ? x > cx : y > cy;
			best = { distance, index: index + ( after ? 1 : 0 ), item, after };
		}
	} );
	return {
		term: section.term,
		index: best.index,
		element: best.item,
		after: best.after,
	};
}

/**
 * Hooks drag and click to the canvas.
 *
 * @param {Object}   canvas        Ref to the element holding the drawing.
 * @param {Object}   layoutRef     Ref to the current reading of the drawing.
 * @param {Function} onDrop        ( id, term, index ) after a drop.
 * @param {Function} onClickPerson ( id ) after a press that did not move.
 * @param {boolean}  enabled       Off while a form or dialog is open.
 */
export function useDrag( canvas, layoutRef, onDrop, onClickPerson, enabled ) {
	const handlers = useRef();
	handlers.current = { onDrop, onClickPerson };

	useEffect( () => {
		const element = canvas.current;
		if ( ! element || ! enabled ) {
			return;
		}
		const document = element.ownerDocument;
		let drag = null;

		const clearDropIndicator = () => {
			document
				.querySelectorAll(
					'.is-labmates-drop-before, .is-labmates-drop-after, .is-labmates-drop-into'
				)
				.forEach( ( indicated ) =>
					indicated.classList.remove(
						'is-labmates-drop-before',
						'is-labmates-drop-after',
						'is-labmates-drop-into'
					)
				);
		};

		// Near the top or bottom of the canvas, it scrolls while the pointer
		// stays there, so a person can be dragged to a section out of sight.
		const view = document.defaultView;
		let scrolling = null;
		const stopScroll = () => {
			view.clearInterval( scrolling );
			scrolling = null;
		};
		const edgeScroll = ( y ) => {
			const edge = 48;
			let step = 0;
			if ( y < edge ) {
				step = -12;
			} else if ( y > view.innerHeight - edge ) {
				step = 12;
			}
			stopScroll();
			if ( step ) {
				scrolling = view.setInterval(
					() => view.scrollBy( 0, step ),
					16
				);
			}
		};

		const down = ( event ) => {
			if ( event.button !== 0 ) {
				return;
			}
			// The controls are buttons of their own.
			if (
				event.target.closest(
					'.labmates-edit-tools, .labmates-edit-add, button'
				)
			) {
				return;
			}
			const li = event.target.closest( '[data-labmates-id]' );
			if ( ! li ) {
				return;
			}
			const id = Number( li.getAttribute( 'data-labmates-id' ) );
			const person = layoutRef.current.people.find(
				( p ) => p.id === id
			);
			drag = {
				id,
				li,
				x: event.clientX,
				y: event.clientY,
				moving: false,
				movable: !! ( person && person.term ),
				target: null,
				pointer: event.pointerId,
			};
			// No text selection, and no block-editor multi-select, while dragging.
			event.preventDefault();
			li.setPointerCapture( event.pointerId );
		};

		const move = ( event ) => {
			if ( ! drag || event.pointerId !== drag.pointer ) {
				return;
			}
			if (
				! drag.moving &&
				Math.hypot( event.clientX - drag.x, event.clientY - drag.y ) <
					THRESHOLD
			) {
				return;
			}
			if ( ! drag.movable ) {
				return;
			}
			drag.moving = true;
			drag.li.classList.add( 'is-labmates-dragging' );
			edgeScroll( event.clientY );
			clearDropIndicator();
			drag.target = dropAt(
				document,
				event.clientX,
				event.clientY,
				drag.id,
				layoutRef.current.sections
			);
			if ( drag.target ) {
				let indicator = 'is-labmates-drop-into';
				if (
					drag.target.element !==
					layoutRef.current.sections.find(
						( s ) => s.term === drag.target.term
					)?.list
				) {
					indicator = drag.target.after
						? 'is-labmates-drop-after'
						: 'is-labmates-drop-before';
				}
				drag.target.element.classList.add( indicator );
			}
		};

		const up = ( event ) => {
			if ( ! drag || event.pointerId !== drag.pointer ) {
				return;
			}
			const done = drag;
			drag = null;
			stopScroll();
			clearDropIndicator();
			done.li.classList.remove( 'is-labmates-dragging' );
			if ( done.li.hasPointerCapture( event.pointerId ) ) {
				done.li.releasePointerCapture( event.pointerId );
			}
			if ( ! done.moving ) {
				handlers.current.onClickPerson( done.id );
				return;
			}
			if ( done.target ) {
				// The element moves at once; the save confirms it, or the
				// drawing is fetched again and puts it back.
				const { element: at, after } = done.target;
				if ( at.tagName === 'UL' ) {
					at.append( done.li );
				} else {
					at.parentNode.insertBefore(
						done.li,
						after ? at.nextSibling : at
					);
				}
				handlers.current.onDrop(
					done.id,
					done.target.term,
					done.target.index
				);
			}
		};

		const cancel = () => {
			stopScroll();
			if ( drag ) {
				drag.li.classList.remove( 'is-labmates-dragging' );
			}
			drag = null;
			clearDropIndicator();
		};

		// The drawing's own links do nothing in the editor.
		const click = ( event ) => {
			if (
				event.target.closest( 'a' ) &&
				! event.target.closest(
					'.labmates-edit-tools, .labmates-edit-add'
				)
			) {
				event.preventDefault();
			}
		};

		element.addEventListener( 'pointerdown', down );
		element.addEventListener( 'pointermove', move );
		element.addEventListener( 'pointerup', up );
		element.addEventListener( 'pointercancel', cancel );
		element.addEventListener( 'click', click );
		return () => {
			element.removeEventListener( 'pointerdown', down );
			element.removeEventListener( 'pointermove', move );
			element.removeEventListener( 'pointerup', up );
			element.removeEventListener( 'pointercancel', cancel );
			element.removeEventListener( 'click', click );
		};
	}, [ canvas, layoutRef, enabled ] );
}
