export function ScoreBadge( { score, band } ) {
	return <span className={ 'stalemender-score stalemender-score-' + band } title={ band }>{ score }</span>;
}

export function BandPill( { band, label } ) {
	return <span className={ 'stalemender-pill stalemender-pill--' + band }>{ label || band }</span>;
}

export function Trend( { value } ) {
	if ( value === null || value === undefined ) {
		return <span className="stalemender-muted">—</span>;
	}
	const v = Number( value );
	const cls = v <= -30 ? 'is-down' : v >= 30 ? 'is-up' : '';
	return <span className={ 'stalemender-trend ' + cls }>{ ( v > 0 ? '+' : '' ) + Math.round( v ) + '%' }</span>;
}
