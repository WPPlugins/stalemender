import { useEffect, useState } from '@wordpress/element';
import { Button, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import data, { api, bandLabel } from './api';
import ScanBar from './ScanBar';
import { ScoreBadge } from './Score';

function Sparkline( { points } ) {
	if ( ! points || points.length < 2 ) {
		return <p className="stalemender-muted">{ __( 'The trend line appears after two completed audits.', 'stalemender' ) }</p>;
	}
	const w = 320;
	const h = 80;
	const xs = points.map( ( p, i ) => ( i / ( points.length - 1 ) ) * ( w - 8 ) + 4 );
	const ys = points.map( ( p ) => h - 4 - ( ( p.avg ?? 0 ) / 100 ) * ( h - 8 ) );
	const d = xs.map( ( x, i ) => ( i ? 'L' : 'M' ) + x.toFixed( 1 ) + ' ' + ys[ i ].toFixed( 1 ) ).join( ' ' );
	return (
		<svg className="stalemender-sparkline" viewBox={ `0 0 ${ w } ${ h }` } width={ w } height={ h } role="img" aria-label={ __( 'Average score trend', 'stalemender' ) }>
			<path d={ d } fill="none" stroke="#2271b1" strokeWidth="2" />
			{ xs.map( ( x, i ) => <circle key={ i } cx={ x } cy={ ys[ i ] } r="3" fill="#2271b1"><title>{ points[ i ].date + ': ' + points[ i ].avg }</title></circle> ) }
		</svg>
	);
}

export default function Dashboard() {
	const [ summary, setSummary ] = useState( null );
	const load = async () => setSummary( await api.get( '/summary' ) );
	useEffect( () => {
		load();
	}, [] );

	const s = summary && summary.summary;
	return (
		<div className="stalemender-app">
			<div className="stalemender-header">
				<h1>{ __( 'Stalemender', 'stalemender' ) }</h1>
				<div>
					<Button variant="secondary" href={ data.auditUrl }>{ __( 'Open audit', 'stalemender' ) }</Button>
					{ data.canManage && <Button variant="tertiary" href={ data.settingsUrl }>{ __( 'Settings', 'stalemender' ) }</Button> }
				</div>
			</div>
			<ScanBar onDone={ load } />
			{ ! summary && <Spinner /> }
			{ s && s.total === 0 && (
				<div className="stalemender-empty">
					<h2>{ __( 'Nothing scored yet', 'stalemender' ) }</h2>
					<p>{ __( 'Run the first audit to score every published post for freshness, thin content, orphan pages and outdated mentions.', 'stalemender' ) }</p>
				</div>
			) }
			{ s && s.total > 0 && (
				<div className="stalemender-cards">
					<div className="stalemender-card">
						<h2>{ __( 'Site freshness', 'stalemender' ) }</h2>
						<div className="stalemender-big">{ s.avg ?? '–' }<small>/100</small></div>
						<div className="stalemender-bands">
							{ Object.entries( s.bands ).map( ( [ band, count ] ) => (
								<a key={ band } className={ 'stalemender-band stalemender-band-' + band } href={ data.auditUrl + '&band=' + band }>
									<strong>{ count }</strong>
									<span>{ summary.labels[ band ] || bandLabel( band ) }</span>
								</a>
							) ) }
						</div>
						<Sparkline points={ summary.history } />
					</div>
					<div className="stalemender-card">
						<h2>{ __( 'Refresh next', 'stalemender' ) }</h2>
						<p className="stalemender-muted">{ summary.refresh_list.length && summary.refresh_list[ 0 ].basis === 'traffic' ? __( 'Ranked by lost search traffic × staleness.', 'stalemender' ) : __( 'Ranked by staleness × internal links. Connect Search Console to rank by traffic.', 'stalemender' ) }</p>
						<ol className="stalemender-list">
							{ summary.refresh_list.map( ( item ) => (
								<li key={ item.post_id }>
									<a href={ data.auditUrl + '&post=' + item.post_id }>{ item.post_title }</a>
									<ScoreBadge score={ item.score } band={ item.band } />
									{ item.reasons.length > 0 && <div className="stalemender-reasons">{ item.reasons.join( ' · ' ) }</div> }
								</li>
							) ) }
						</ol>
					</div>
					<div className="stalemender-card">
						<h2>{ __( 'Workflow', 'stalemender' ) }</h2>
						<ul className="stalemender-kv">
							{ [ 'needs_update', 'in_progress', 'reviewed', 'merge', 'delete' ].map( ( st ) => (
								<li key={ st }><a href={ data.auditUrl + '&status=' + st }>{ { needs_update: __( 'Needs update', 'stalemender' ), in_progress: __( 'In progress', 'stalemender' ), reviewed: __( 'Reviewed', 'stalemender' ), merge: __( 'Merge', 'stalemender' ), delete: __( 'Delete', 'stalemender' ) }[ st ] }</a><strong>{ s.status[ st ] || 0 }</strong></li>
							) ) }
						</ul>
						<h3>{ __( 'Review schedule', 'stalemender' ) }</h3>
						{ summary.review && summary.review.enabled ? (
							<ul className="stalemender-kv stalemender-kv--review">
								<li><a href={ data.auditUrl + '&review_state=overdue&orderby=review_due&order=ASC' }>{ __( 'Overdue for review', 'stalemender' ) }</a><strong>{ summary.review.overdue }</strong></li>
								<li><a href={ data.auditUrl + '&review_state=due_soon&orderby=review_due&order=ASC' }>{ __( 'Due in the next 30 days', 'stalemender' ) }</a><strong>{ summary.review.due_soon }</strong></li>
							</ul>
						) : (
							<p className="stalemender-muted">{ __( 'No review cycle set.', 'stalemender' ) } { data.canManage && <a href={ data.settingsUrl }>{ __( 'Set one in Settings → General.', 'stalemender' ) }</a> }</p>
						) }
						<h3>{ __( 'Search Console', 'stalemender' ) }</h3>
						<p className="stalemender-muted">
							{ summary.gsc.has_data
								? sprintf( __( 'Connected · last sync %s', 'stalemender' ), summary.gsc.last_sync && summary.gsc.last_sync.at ? new Date( summary.gsc.last_sync.at * 1000 ).toLocaleString() : '–' )
								: __( 'Not connected. Add a service-account key in Settings → Search Console to rank by lost clicks.', 'stalemender' ) }
						</p>
						{ summary.ai_usage.calls > 0 && <p className="stalemender-muted">{ sprintf( __( 'AI briefs (30 days): %1$d calls, %2$d tokens', 'stalemender' ), summary.ai_usage.calls, summary.ai_usage.tokens_in + summary.ai_usage.tokens_out ) }</p> }
					</div>
				</div>
			) }
		</div>
	);
}
