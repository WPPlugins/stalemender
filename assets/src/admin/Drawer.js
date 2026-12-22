import { useEffect, useState } from '@wordpress/element';
import { Button, SelectControl, Spinner, TextareaControl, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api, relative, STATUSES, statusLabel } from './api';
import { ScoreBadge } from './Score';
import { ReviewDue, overrideOptions, overrideValue } from './Review';

function SignalRow( { id, s } ) {
	const pct = s.factor === null ? null : Math.round( s.factor * 100 );
	return (
		<li className="stalemender-signal">
			<div className="stalemender-signal__head">
				<span>{ s.label }</span>
				<span className="stalemender-muted">{ s.points === null ? __( 'no data · weight redistributed', 'stalemender' ) : sprintf( __( '%1$s / %2$s pts', 'stalemender' ), s.points, s.effective ) }</span>
			</div>
			{ pct !== null && <div className="stalemender-progress stalemender-progress--thin"><span style={ { width: pct + '%' } } className={ pct >= 75 ? 'is-good' : pct >= 40 ? 'is-mid' : 'is-bad' } /></div> }
			<div className="stalemender-signal__detail">{ detail( id, s ) }</div>
		</li>
	);
}

function detail( id, s ) {
	const d = s.details || {};
	switch ( id ) {
		case 'age':
			return sprintf( __( '%1$d days since %2$s', 'stalemender' ), d.days, d.basis === 'reviewed' ? __( 'last review', 'stalemender' ) : __( 'last update', 'stalemender' ) );
		case 'traffic':
			return d.has_data ? sprintf( __( '%1$d clicks vs %2$d previous (%3$s%%), avg position %4$s', 'stalemender' ), d.clicks, d.prev, d.trend_pct, d.position ?? '–' ) : __( 'No Search Console data for this URL.', 'stalemender' );
		case 'mentions':
			return sprintf( __( '%d outdated mentions', 'stalemender' ), ( d.mentions || [] ).length );
		case 'words':
			return sprintf( __( '%1$d words · typical %2$d', 'stalemender' ), d.words, d.median );
		case 'inbound':
			return d.orphan ? __( 'Orphan: no internal links point here.', 'stalemender' ) : sprintf( __( '%d internal links point here', 'stalemender' ), d.inbound );
		case 'structure':
			return sprintf( __( '%1$d H2 headings · %2$d images%3$s', 'stalemender' ), d.h2_count, d.image_count, d.has_featured ? ' · ' + __( 'featured image', 'stalemender' ) : '' );
		case 'meta':
			return s.value ? sprintf( __( 'Meta description present (%d chars)', 'stalemender' ), d.length ) : __( 'No meta description or excerpt.', 'stalemender' );
		case 'broken':
			return d.checked ? sprintf( __( '%1$d of %2$d external links broken', 'stalemender' ), d.broken, d.external ) : sprintf( __( '%d external links, not checked', 'stalemender' ), d.external );
		case 'duplicate':
			return s.value ? sprintf( __( 'Duplicate %s', 'stalemender' ), [ d.title && 'title', d.h1 && 'H1', d.slug && 'slug' ].filter( Boolean ).join( ', ' ) ) + ( d.with && d.with.length ? ' (#' + d.with.join( ', #' ) + ')' : '' ) : __( 'Unique title', 'stalemender' );
		default:
			return '';
	}
}

export default function Drawer( { postId, users, aiEnabled, onClose, onChange } ) {
	const [ post, setPost ] = useState( null );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ estimate, setEstimate ] = useState( null );

	const load = async () => {
		try {
			setPost( await api.get( '/posts/' + postId ) );
		} catch ( e ) {
			setError( e.message );
		}
	};
	useEffect( () => {
		setPost( null );
		setEstimate( null );
		load();
	}, [ postId ] );

	const patch = async ( body ) => {
		setBusy( true );
		try {
			setPost( await api.patch( '/posts/' + postId, body ) );
			onChange && onChange();
		} catch ( e ) {
			setError( e.message );
		}
		setBusy( false );
	};
	const addNote = async () => {
		if ( ! note.trim() ) {
			return;
		}
		setBusy( true );
		try {
			const res = await api.post( '/posts/' + postId + '/notes', { body: note } );
			setPost( ( p ) => ( { ...p, notes: res.notes } ) );
			setNote( '' );
		} catch ( e ) {
			setError( e.message );
		}
		setBusy( false );
	};
	const ignoreMention = ( match ) => patch( { ignored_mentions: [ ...( post.ignored_mentions || [] ), match ] } );
	const unignore = ( match ) => patch( { ignored_mentions: ( post.ignored_mentions || [] ).filter( ( m ) => m !== match ) } );
	const rescan = async () => {
		setBusy( true );
		try {
			setPost( await api.post( '/posts/' + postId + '/rescan' ) );
			onChange && onChange();
		} catch ( e ) {
			setError( e.message );
		}
		setBusy( false );
	};
	const estimateBrief = async () => {
		setBusy( true );
		try {
			setEstimate( await api.post( '/posts/' + postId + '/ai-brief', { estimate: true } ) );
		} catch ( e ) {
			setError( e.message );
		}
		setBusy( false );
	};
	const generateBrief = async () => {
		setBusy( true );
		try {
			const res = await api.post( '/posts/' + postId + '/ai-brief' );
			setPost( ( p ) => ( { ...p, notes: res.notes } ) );
			setEstimate( null );
		} catch ( e ) {
			setError( e.message );
		}
		setBusy( false );
	};

	return (
		<div className="stalemender-drawer" role="dialog" aria-label={ __( 'Post details', 'stalemender' ) }>
			<div className="stalemender-drawer__backdrop" onClick={ onClose } />
			<div className="stalemender-drawer__panel">
				<button type="button" className="stalemender-drawer__close" onClick={ onClose } aria-label={ __( 'Close', 'stalemender' ) }>×</button>
				{ error && <Notice status="error" isDismissible onRemove={ () => setError( '' ) }>{ error }</Notice> }
				{ ! post && ! error && <Spinner /> }
				{ post && (
					<>
						<div className="stalemender-drawer__head">
							<ScoreBadge score={ post.score } band={ post.band } />
							<div>
								<h2>{ post.post_title }</h2>
								<div className="stalemender-muted">
									{ post.post_type_label } · { sprintf( __( 'updated %s', 'stalemender' ), post.modified_human + ' ' + __( 'ago', 'stalemender' ) ) } · <a href={ post.permalink } target="_blank" rel="noreferrer">{ __( 'View', 'stalemender' ) }</a> · <a href={ post.edit_link }>{ __( 'Edit', 'stalemender' ) }</a>
								</div>
							</div>
						</div>

						<div className="stalemender-drawer__workflow">
							<SelectControl label={ __( 'Status', 'stalemender' ) } value={ post.status } onChange={ ( v ) => patch( { status: v } ) } options={ STATUSES.map( ( s ) => ( { label: statusLabel( s ), value: s } ) ) } __nextHasNoMarginBottom />
							<SelectControl label={ __( 'Assignee', 'stalemender' ) } value={ post.assignee ? String( post.assignee ) : '' } onChange={ ( v ) => patch( { assignee: v ? parseInt( v, 10 ) : null } ) } options={ [ { label: __( 'Unassigned', 'stalemender' ), value: '' }, ...users.map( ( u ) => ( { label: u.name, value: String( u.id ) } ) ) ] } __nextHasNoMarginBottom />
							<SelectControl label={ __( 'Review schedule', 'stalemender' ) } value={ overrideValue( post.review_months ) } disabled={ busy } onChange={ ( v ) => patch( { review_months: v } ) } options={ overrideOptions( post.review_default ) } __nextHasNoMarginBottom />
							<div className="stalemender-drawer__review" role="status" aria-live="polite">
								<span className="stalemender-drawer__label">{ __( 'Next review', 'stalemender' ) }</span>
								<ReviewDue due={ post.review_due } state={ post.review_state } days={ post.review_days } />
							</div>
							<div className="stalemender-drawer__buttons">
								<Button variant="primary" disabled={ busy } onClick={ () => patch( { reviewed: true } ) }>{ __( 'Mark reviewed', 'stalemender' ) }</Button>
								<Button variant="secondary" disabled={ busy } onClick={ rescan }>{ __( 'Re-score', 'stalemender' ) }</Button>
							</div>
						</div>
						{ post.reviewed_at && <p className="stalemender-muted">{ sprintf( __( 'Last reviewed %s', 'stalemender' ), relative( post.reviewed_at ) ) }</p> }

						<h3>{ __( 'Score breakdown', 'stalemender' ) }</h3>
						<ul className="stalemender-signals">
							{ Object.entries( post.signals || {} ).map( ( [ id, s ] ) => <SignalRow key={ id } id={ id } s={ s } /> ) }
						</ul>

						<h3>{ __( 'Outdated mentions', 'stalemender' ) }</h3>
						{ post.mentions.length === 0 && <p className="stalemender-muted">{ __( 'Nothing detected.', 'stalemender' ) }</p> }
						<ul className="stalemender-mentions">
							{ post.mentions.map( ( m, i ) => (
								<li key={ i }>
									<span className={ 'stalemender-pill stalemender-pill--' + m.type }>{ m.type }</span> <code>{ m.match }</code> <em className="stalemender-muted">{ m.snippet }</em>
									<Button variant="link" size="small" onClick={ () => ignoreMention( m.match ) }>{ __( 'Ignore', 'stalemender' ) }</Button>
								</li>
							) ) }
						</ul>
						{ post.ignored_mentions && post.ignored_mentions.length > 0 && (
							<p className="stalemender-muted">{ __( 'Ignored:', 'stalemender' ) } { post.ignored_mentions.map( ( m ) => <span key={ m } className="stalemender-chip"><code>{ m }</code><button type="button" className="stalemender-chip__x" onClick={ () => unignore( m ) } aria-label={ __( 'Stop ignoring', 'stalemender' ) }>×</button></span> ) }</p>
						) }

						<h3>{ __( 'Internal links pointing here', 'stalemender' ) }</h3>
						{ post.inbound.length === 0 ? <p className="stalemender-muted">{ __( 'None — this post is an orphan.', 'stalemender' ) }</p> : (
							<ul className="stalemender-inbound">
								{ post.inbound.map( ( l ) => <li key={ l.source_id }><a href={ window.stalemenderData.adminUrl + 'post.php?action=edit&post=' + l.source_id }>{ l.post_title }</a>{ l.anchor && <span className="stalemender-muted"> — “{ l.anchor }”</span> }</li> ) }
							</ul>
						) }

						<h3>{ __( 'Notes', 'stalemender' ) }</h3>
						<TextareaControl value={ note } onChange={ setNote } rows={ 3 } placeholder={ __( 'Add a note for the team…', 'stalemender' ) } __nextHasNoMarginBottom />
						<div className="stalemender-drawer__buttons">
							<Button variant="secondary" disabled={ busy || ! note.trim() } onClick={ addNote }>{ __( 'Add note', 'stalemender' ) }</Button>
							{ aiEnabled && ! estimate && <Button variant="tertiary" disabled={ busy } onClick={ estimateBrief }>{ __( 'AI refresh brief…', 'stalemender' ) }</Button> }
						</div>
						{ estimate && (
							<div className="stalemender-estimate">
								<p>{ estimate.provider === 'wordpress'
									? sprintf( __( 'This will send about %d tokens to the AI provider connected under Settings → Connectors. None of your content is sent until you confirm.', 'stalemender' ), estimate.tokens )
									: sprintf( __( 'This will send about %1$d tokens to %2$s (≈ $%3$s). Nothing is sent until you confirm.', 'stalemender' ), estimate.tokens, estimate.provider, Number( estimate.cost ).toFixed( 4 ) ) }</p>
								<Button variant="primary" disabled={ busy } onClick={ generateBrief }>{ __( 'Generate brief', 'stalemender' ) }</Button> <Button variant="link" onClick={ () => setEstimate( null ) }>{ __( 'Cancel', 'stalemender' ) }</Button>
							</div>
						) }
						<ul className="stalemender-notes">
							{ post.notes.map( ( n ) => (
								<li key={ n.id } className={ 'stalemender-note stalemender-note--' + n.kind }>
									<div className="stalemender-note__meta">{ n.author } · { relative( n.created_at ) }{ n.kind === 'ai_brief' && <span className="stalemender-pill">{ __( 'AI brief', 'stalemender' ) }</span> }</div>
									<div className="stalemender-note__body">{ n.body }</div>
								</li>
							) ) }
						</ul>
					</>
				) }
			</div>
		</div>
	);
}
