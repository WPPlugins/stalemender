import { __, _n, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

export const REVIEW_CHOICES = [ 1, 3, 6, 12, 18, 24, 36 ];

export const REVIEW_STATES = [ 'overdue', 'due_soon', 'scheduled', 'none' ];

export function monthsLabel( months ) {
	if ( ! months ) {
		return __( 'Off', 'stalemender' );
	}
	return sprintf( _n( 'Every %d month', 'Every %d months', months, 'stalemender' ), months );
}

export function reviewStateLabel( state ) {
	return {
		overdue: __( 'Overdue', 'stalemender' ),
		due_soon: __( 'Due soon', 'stalemender' ),
		scheduled: __( 'Scheduled', 'stalemender' ),
		none: __( 'No schedule', 'stalemender' ),
	}[ state ] || state;
}

export function reviewFilterLabel( state ) {
	return {
		overdue: __( 'Review: Overdue', 'stalemender' ),
		due_soon: __( 'Review: Due in 30 days', 'stalemender' ),
		scheduled: __( 'Review: Scheduled', 'stalemender' ),
		none: __( 'Review: No schedule', 'stalemender' ),
	}[ state ] || state;
}

export function formatDay( ymd ) {
	return ymd ? dateI18n( getSettings().formats.date, ymd + 'T12:00:00' ) : '';
}

export function reviewHint( days ) {
	if ( days === null || days === undefined ) {
		return '';
	}
	if ( days === 0 ) {
		return __( 'Due today', 'stalemender' );
	}
	return days < 0
		? sprintf( _n( 'Overdue by %d day', 'Overdue by %d days', -days, 'stalemender' ), -days )
		: sprintf( _n( 'Due in %d day', 'Due in %d days', days, 'stalemender' ), days );
}

/**
 * Due date, a text state label (never colour alone) and a days hint.
 */
export function ReviewDue( { due, state, days } ) {
	if ( ! due ) {
		return <span className="stalemender-muted">{ __( 'No schedule', 'stalemender' ) }</span>;
	}
	return (
		<span className={ 'stalemender-review stalemender-review--' + state }>
			<span className="stalemender-review__date">{ formatDay( due ) }</span>
			<span className={ 'stalemender-pill stalemender-pill--review-' + state }>{ reviewStateLabel( state ) }</span>
			<span className="stalemender-review__hint">{ reviewHint( days ) }</span>
		</span>
	);
}

/**
 * Value for a per-post override select.
 */
export function overrideValue( months ) {
	if ( months === null || months === undefined ) {
		return 'default';
	}
	return months === 0 ? 'never' : String( months );
}

export function overrideOptions( siteDefault ) {
	return [
		{ label: siteDefault ? sprintf( _n( 'Site default (every %d month)', 'Site default (every %d months)', siteDefault, 'stalemender' ), siteDefault ) : __( 'Site default (off)', 'stalemender' ), value: 'default' },
		...REVIEW_CHOICES.map( ( m ) => ( { label: monthsLabel( m ), value: String( m ) } ) ),
		{ label: __( 'Never', 'stalemender' ), value: 'never' },
	];
}
