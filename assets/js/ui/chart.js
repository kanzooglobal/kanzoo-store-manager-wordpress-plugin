/**
 * The portal's chart.
 *
 * Drawn with elements and percentages rather than a charting library. That is
 * a deliberate trade: a bar whose height is a percentage of its container is
 * responsive at every width without measuring anything, reads correctly when
 * the page is zoomed, prints, and costs the client no third-party download on
 * a screen they open every morning.
 *
 * The bars themselves are decorative — the figures they stand for are also
 * listed in a table underneath, which is the version a screen reader, a
 * keyboard and anyone who wants the exact number actually uses.
 */

import { el } from '../core/dom.js';
import { table } from './components.js';

/** How many labels the horizontal axis will show, however many bars there are. */
const MAX_AXIS_LABELS = 5;

/**
 * A bar chart with a readable table beneath it.
 *
 * @param {Object} options `points`, `formatValue`, `strings`, `compact`,
 *                        `columns`, `caption`.
 *
 * @return {HTMLElement} Figure.
 */
export function barChart( options = {} ) {
	const {
		points = [],
		formatValue = ( value ) => String( value ),
		strings = {},
		compact = false,
		columns = null,
		caption = '',
	} = options;

	const values = points.map( ( point ) => Number( point.value ) || 0 );
	const peak = values.reduce( ( highest, value ) => Math.max( highest, value ), 0 );
	const scale = niceCeiling( peak );

	const figure = el( 'figure', { class: `kzsm-chart${ compact ? ' kzsm-chart--compact' : '' }` } );

	if ( points.length === 0 ) {
		figure.append( el( 'p', { class: 'kzsm-chart__empty' }, strings.chartNoSales ) );

		return figure;
	}

	const bars = el(
		'div',
		{ class: 'kzsm-chart__bars' },
		points.map( ( point, index ) =>
			el(
				'div',
				{ class: 'kzsm-chart__bar', dataset: { index: String( index ) } },
				el( 'span', {
					class: 'kzsm-chart__fill',
					// A period that took nothing still gets a sliver, so the
					// chart reads as "nothing here" rather than as a gap where
					// no data was collected.
					style: { height: scale > 0 ? `${ Math.max( 1, ( values[ index ] / scale ) * 100 ) }%` : '1%' },
				} )
			)
		)
	);

	const readout = el( 'div', { class: 'kzsm-chart__readout', hidden: true } );
	const plot = el(
		'div',
		{ class: 'kzsm-chart__plot', 'aria-hidden': 'true' },
		compact ? null : gridlines( scale, formatValue ),
		bars,
		readout
	);

	trackPointer( plot, bars, readout, points, formatValue );

	figure.append( plot );

	if ( ! compact ) {
		figure.append( axis( points ) );
	}

	if ( peak <= 0 ) {
		figure.append( el( 'p', { class: 'kzsm-chart__empty' }, strings.chartNoSales ) );
	}

	if ( columns ) {
		figure.append(
			el(
				'details',
				{ class: 'kzsm-chart__details' },
				el( 'summary', {}, strings.showTheNumbers ),
				table( { caption: caption || strings.showTheNumbers, columns, rows: points } )
			)
		);
	}

	return figure;
}

/**
 * The top of the scale, rounded up to a figure a person would choose.
 *
 * Scaling to the tallest bar makes the axis read "£1,441.12", which is not a
 * scale, it is one day's takings written at the top of a chart. Rounding up to
 * the next round figure also leaves the tallest bar a little headroom, so it
 * reads as the tallest rather than as one that ran out of room.
 *
 * @param {number} value Highest value in the series.
 *
 * @return {number} Top of the scale.
 */
function niceCeiling( value ) {
	if ( ! ( value > 0 ) ) {
		return 0;
	}

	const magnitude = Math.pow( 10, Math.floor( Math.log10( value ) ) );
	const steps = [ 1, 1.5, 2, 2.5, 3, 4, 5, 7.5, 10 ];
	const normalised = value / magnitude;

	return magnitude * ( steps.find( ( step ) => normalised <= step ) || 10 );
}

/**
 * The horizontal rules behind the bars, labelled with their values.
 *
 * @param {number}   scale       Top of the scale.
 * @param {Function} formatValue Value formatter.
 *
 * @return {HTMLElement} Gridlines.
 */
function gridlines( scale, formatValue ) {
	// A period that took nothing has no scale to draw. Three rules all labelled
	// zero would look like a scale and mean nothing, so only the baseline is
	// drawn and the note under the chart says what happened.
	const steps = scale > 0 ? [ 1, 0.5, 0 ] : [ 0 ];

	return el(
		'div',
		{ class: 'kzsm-chart__grid' },
		steps.map( ( fraction ) =>
			el(
				'div',
				{ class: 'kzsm-chart__gridline', style: { bottom: `${ fraction * 100 }%` } },
				el( 'span', { class: 'kzsm-chart__gridlabel' }, formatValue( scale * fraction ) )
			)
		)
	);
}

/**
 * The labels under the bars.
 *
 * On a ninety-day chart every label would overlap its neighbour and none of
 * them would be readable, so a fixed few are spread evenly from the first bar
 * to the last. Spacing them evenly rather than thinning by a step is what stops
 * the final two landing on top of each other, which is where a phone ran out of
 * room first.
 *
 * Each one is placed over the middle of the bar it names. A label is far wider
 * than its bar, so the two at the ends are pulled inwards to sit inside the
 * chart: `text-align` cannot do this, because alignment only moves text that
 * has room to move, and these have none.
 *
 * @param {Array<Object>} points Series.
 *
 * @return {HTMLElement} Axis.
 */
function axis( points ) {
	const wanted = Math.min( MAX_AXIS_LABELS, points.length );
	const labels = [];

	for ( let position = 0; position < wanted; position += 1 ) {
		const index = wanted < 2 ? 0 : Math.round( ( position * ( points.length - 1 ) ) / ( wanted - 1 ) );
		const anchor = position === 0 ? 'start' : position === wanted - 1 ? 'end' : '';

		labels.push(
			el(
				'span',
				{
					class: `kzsm-chart__tick${ anchor ? ` kzsm-chart__tick--${ anchor }` : '' }`,
					style: { left: `${ ( ( index + 0.5 ) / points.length ) * 100 }%` },
				},
				points[ index ].label
			)
		);
	}

	return el(
		'div',
		{ class: 'kzsm-chart__axis', 'aria-hidden': 'true' },
		// How many were drawn, so a narrow screen can thin them further in the
		// stylesheet. Deciding that here would need the width, which this has
		// no way of knowing and no way of hearing about when it changes.
		el( 'div', { class: 'kzsm-chart__ticks', dataset: { labels: String( labels.length ) } }, labels )
	);
}

/**
 * Show the figure for whichever bar the pointer is over.
 *
 * @param {HTMLElement}   plot        Plot area.
 * @param {HTMLElement}   bars        Bars container.
 * @param {HTMLElement}   readout     Floating readout.
 * @param {Array<Object>} points      Series.
 * @param {Function}      formatValue Value formatter.
 */
function trackPointer( plot, bars, readout, points, formatValue ) {
	let active = -1;

	const clear = () => {
		if ( active >= 0 && bars.children[ active ] ) {
			bars.children[ active ].classList.remove( 'is-active' );
		}

		active = -1;
		readout.hidden = true;
	};

	plot.addEventListener( 'pointermove', ( event ) => {
		const box = bars.getBoundingClientRect();

		if ( box.width <= 0 ) {
			return;
		}

		const ratio = ( event.clientX - box.left ) / box.width;
		const index = Math.min( points.length - 1, Math.max( 0, Math.floor( ratio * points.length ) ) );

		if ( index === active ) {
			return;
		}

		clear();

		active = index;
		bars.children[ index ].classList.add( 'is-active' );

		readout.textContent = '';
		readout.append(
			el( 'span', { class: 'kzsm-chart__readout-label' }, points[ index ].full || points[ index ].label ),
			el( 'span', { class: 'kzsm-chart__readout-value' }, formatValue( points[ index ].value ) )
		);

		/*
		 * Parked in whichever top corner the pointer is furthest from. Anchored
		 * over its own bar it would cover the very column being read, and at
		 * either end of the range it would be cut off by the edge of the card.
		 */
		readout.classList.toggle( 'kzsm-chart__readout--right', index < points.length / 2 );
		readout.hidden = false;
	} );

	plot.addEventListener( 'pointerleave', clear );
}
