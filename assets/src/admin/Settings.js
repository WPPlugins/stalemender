import { useEffect, useState } from '@wordpress/element';
import { Button, CheckboxControl, Notice, RangeControl, SelectControl, Spinner, TextControl, TextareaControl, ToggleControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from './api';
import { REVIEW_CHOICES, monthsLabel } from './Review';

const TABS = [
	[ 'general', __( 'General', 'stalemender' ) ],
	[ 'signals', __( 'Signals', 'stalemender' ) ],
	[ 'gsc', __( 'Search Console', 'stalemender' ) ],
	[ 'ai', __( 'AI assist', 'stalemender' ) ],
	[ 'digest', __( 'Email digest', 'stalemender' ) ],
	[ 'advanced', __( 'Advanced', 'stalemender' ) ],
];

const SIGNAL_LABELS = {
	age: __( 'Age since update', 'stalemender' ),
	traffic: __( 'Search traffic trend (needs GSC)', 'stalemender' ),
	mentions: __( 'Outdated mentions', 'stalemender' ),
	words: __( 'Length vs. typical', 'stalemender' ),
	inbound: __( 'Internal inbound links', 'stalemender' ),
	structure: __( 'Structure (H2s, images)', 'stalemender' ),
	meta: __( 'Meta description', 'stalemender' ),
	broken: __( 'Outbound links working', 'stalemender' ),
	duplicate: __( 'Unique title', 'stalemender' ),
};

export default function Settings() {
	const [ tab, setTab ] = useState( () => new URLSearchParams( window.location.search ).get( 'tab' ) || 'general' );
	const [ s, setS ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ aiKey, setAiKey ] = useState( '' );
	const [ gscJson, setGscJson ] = useState( '' );
	const [ sites, setSites ] = useState( null );
	const [ postTypes, setPostTypes ] = useState( [] );

	useEffect( () => {
		api.get( '/settings' ).then( setS );
		window.wp.apiFetch( { path: '/wp/v2/types' } ).then( ( t ) => setPostTypes( Object.values( t ).filter( ( x ) => ! [ 'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_font_family', 'wp_font_face', 'wp_global_styles' ].includes( x.slug ) ) ) ).catch( () => {} );
	}, [] );

	const set = ( k, v ) => setS( ( x ) => ( { ...x, [ k ]: v } ) );
	const save = async ( extra ) => {
		setBusy( true );
		try {
			const body = { ...s, ...( extra || {} ) };
			if ( aiKey ) {
				body.ai_key = aiKey;
			}
			delete body.ai_key_hint;
			delete body.ai_core_supported;
			delete body.connectors_url;
			setS( await api.post( '/settings', body ) );
			setAiKey( '' );
			setNotice( { status: 'success', text: __( 'Settings saved.', 'stalemender' ) } );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setBusy( false );
	};
	const uploadGsc = async () => {
		setBusy( true );
		try {
			setS( await api.post( '/gsc/credentials', { json: gscJson } ) );
			setGscJson( '' );
			setNotice( { status: 'success', text: __( 'Service account saved. Now add its email as a user on your Search Console property, then pick the property below.', 'stalemender' ) } );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setBusy( false );
	};
	const loadSites = async () => {
		setBusy( true );
		try {
			setSites( ( await api.get( '/gsc/sites' ) ).sites );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setBusy( false );
	};
	const syncNow = async () => {
		setBusy( true );
		try {
			const r = await api.post( '/gsc/sync' );
			setNotice( { status: 'success', text: sprintf( __( 'Synced %1$d rows: %2$d posts matched, %3$d pages unmatched.', 'stalemender' ), r.rows, r.matched, r.unmatched ) } );
			setS( await api.get( '/settings' ) );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setBusy( false );
	};
	const onFile = ( e ) => {
		const f = e.target.files && e.target.files[ 0 ];
		if ( ! f ) {
			return;
		}
		const reader = new FileReader();
		reader.onload = () => setGscJson( String( reader.result ) );
		reader.readAsText( f );
	};

	if ( ! s ) {
		return <Spinner />;
	}
	const weightSum = Object.values( s.weights ).reduce( ( a, b ) => a + Number( b ), 0 );

	return (
		<div className="stalemender-app stalemender-settings">
			<div className="stalemender-header"><h1>{ __( 'Stalemender settings', 'stalemender' ) }</h1></div>
			{ notice && <Notice status={ notice.status } isDismissible onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }
			<nav className="stalemender-tabsbar">
				{ TABS.map( ( [ id, label ] ) => <button key={ id } type="button" className={ tab === id ? 'is-active' : '' } onClick={ () => setTab( id ) }>{ label }</button> ) }
			</nav>

			<div className="stalemender-card">
				{ tab === 'general' && (
					<>
						<h2>{ __( 'What to audit', 'stalemender' ) }</h2>
						<div className="stalemender-checks">
							{ postTypes.map( ( t ) => (
								<CheckboxControl key={ t.slug } label={ t.name } checked={ s.post_types.includes( t.slug ) } onChange={ ( on ) => set( 'post_types', on ? [ ...s.post_types, t.slug ] : s.post_types.filter( ( x ) => x !== t.slug ) ) } __nextHasNoMarginBottom />
							) ) }
						</div>
						<TextControl label={ __( 'Exclude post IDs (comma separated)', 'stalemender' ) } value={ ( s.excluded_ids || [] ).join( ', ' ) } onChange={ ( v ) => set( 'excluded_ids', v.split( /[\s,]+/ ).filter( Boolean ) ) } __nextHasNoMarginBottom />
						<TextControl label={ __( 'Exclude category IDs (comma separated)', 'stalemender' ) } value={ ( s.excluded_terms || [] ).join( ', ' ) } onChange={ ( v ) => set( 'excluded_terms', v.split( /[\s,]+/ ).filter( Boolean ) ) } __nextHasNoMarginBottom />
						<RangeControl label={ __( 'Refresh list size', 'stalemender' ) } min={ 1 } max={ 50 } value={ Number( s.refresh_list_size ) } onChange={ ( v ) => set( 'refresh_list_size', v ) } __nextHasNoMarginBottom />
						<h2 className="stalemender-section">{ __( 'Review schedule', 'stalemender' ) }</h2>
						<p className="description">{ __( 'Flag content for a fixed review cycle, whatever its score. The next review is due this many months after the post was last edited or marked reviewed, whichever is later; editing a post moves its date forward. Single posts can override this in the audit drawer. The Freshness Score is not affected.', 'stalemender' ) }</p>
						<div className="stalemender-grid2 stalemender-review-settings">
							{ postTypes.filter( ( t ) => s.post_types.includes( t.slug ) ).map( ( t ) => (
								<SelectControl key={ t.slug } label={ sprintf( __( '%s: review every', 'stalemender' ), t.name ) } value={ String( ( s.review_months || {} )[ t.slug ] || 0 ) } onChange={ ( v ) => set( 'review_months', { ...( s.review_months || {} ), [ t.slug ]: parseInt( v, 10 ) } ) } options={ [ { label: monthsLabel( 0 ), value: '0' }, ...REVIEW_CHOICES.map( ( m ) => ( { label: monthsLabel( m ), value: String( m ) } ) ) ] } __nextHasNoMarginBottom />
							) ) }
						</div>
					</>
				) }
				{ tab === 'signals' && (
					<>
						<h2>{ __( 'Signal weights', 'stalemender' ) }</h2>
						<p className="description">{ sprintf( __( 'Weights are normalised to 100 on save (current sum: %d). Disabled or no-data signals have their weight redistributed.', 'stalemender' ), weightSum ) }</p>
						{ Object.keys( SIGNAL_LABELS ).map( ( id ) => (
							<div key={ id } className="stalemender-weight">
								<ToggleControl label={ SIGNAL_LABELS[ id ] } checked={ !! s.signals_enabled[ id ] } onChange={ ( on ) => set( 'signals_enabled', { ...s.signals_enabled, [ id ]: on } ) } __nextHasNoMarginBottom />
								<RangeControl value={ Number( s.weights[ id ] ) } min={ 0 } max={ 50 } disabled={ ! s.signals_enabled[ id ] } onChange={ ( v ) => set( 'weights', { ...s.weights, [ id ]: v } ) } __nextHasNoMarginBottom />
							</div>
						) ) }
						<h3>{ __( 'Thresholds', 'stalemender' ) }</h3>
						<div className="stalemender-grid2">
							<TextControl type="number" label={ __( 'Fresh until (days since update)', 'stalemender' ) } value={ s.age_fresh_days } onChange={ ( v ) => set( 'age_fresh_days', v ) } __nextHasNoMarginBottom />
							<TextControl type="number" label={ __( 'Age score reaches zero at (days)', 'stalemender' ) } value={ s.age_zero_days } onChange={ ( v ) => set( 'age_zero_days', v ) } __nextHasNoMarginBottom />
							<TextControl type="number" label={ __( 'Decay threshold (% drop in clicks)', 'stalemender' ) } value={ s.decay_threshold } onChange={ ( v ) => set( 'decay_threshold', v ) } __nextHasNoMarginBottom />
							<TextControl type="number" label={ __( 'Minimum previous clicks to flag decay', 'stalemender' ) } value={ s.decay_min_clicks } onChange={ ( v ) => set( 'decay_min_clicks', v ) } __nextHasNoMarginBottom />
						</div>
						<ToggleControl label={ __( 'Check outbound links (off by default)', 'stalemender' ) } help={ __( 'Turning this on lets your server contact the external sites your posts link to, to see whether those links still work. It sends a HEAD request, at most 20 links per post, cached for 7 days, only while an audit you started is running.', 'stalemender' ) } checked={ !! s.check_outbound } onChange={ ( v ) => set( 'check_outbound', v ) } __nextHasNoMarginBottom />
					</>
				) }
				{ tab === 'gsc' && (
					<>
						<h2>{ __( 'Google Search Console', 'stalemender' ) }</h2>
						{ s.gsc_connected ? (
							<>
								<p>{ sprintf( __( 'Service account: %s', 'stalemender' ), s.gsc_account_email ) } <Button variant="link" isDestructive onClick={ async () => { setS( await api.del( '/gsc/credentials' ) ); } }>{ __( 'Remove', 'stalemender' ) }</Button></p>
								<p className="description">{ __( 'Add this email as a user (Full or Restricted) on your property in Search Console → Settings → Users and permissions.', 'stalemender' ) }</p>
								<div className="stalemender-inline">
									<TextControl label={ __( 'Property', 'stalemender' ) } value={ s.gsc_property } onChange={ ( v ) => set( 'gsc_property', v ) } placeholder="sc-domain:example.com" __nextHasNoMarginBottom />
									<Button variant="secondary" disabled={ busy } onClick={ loadSites }>{ __( 'List properties', 'stalemender' ) }</Button>
								</div>
								{ sites && ( sites.length ? <ul className="stalemender-sites">{ sites.map( ( x ) => <li key={ x }><Button variant="link" onClick={ () => set( 'gsc_property', x ) }>{ x }</Button></li> ) }</ul> : <p className="stalemender-muted">{ __( 'The service account has no properties yet.', 'stalemender' ) }</p> ) }
								<ToggleControl label={ __( 'Enable nightly sync (03:00 site time)', 'stalemender' ) } checked={ !! s.gsc_enabled } onChange={ ( v ) => set( 'gsc_enabled', v ) } __nextHasNoMarginBottom />
								<p><Button variant="secondary" disabled={ busy || ! s.gsc_enabled || ! s.gsc_property } onClick={ syncNow }>{ __( 'Sync now', 'stalemender' ) }</Button> <span className="stalemender-muted">{ __( 'Save first if you changed the property.', 'stalemender' ) }</span></p>
								{ s.gsc_last_sync && <p className="stalemender-muted">{ s.gsc_last_sync.error ? sprintf( __( 'Last sync failed: %s', 'stalemender' ), s.gsc_last_sync.error ) : sprintf( __( 'Last sync: %1$d posts matched, %2$d URLs unmatched.', 'stalemender' ), s.gsc_last_sync.matched, s.gsc_last_sync.unmatched ) }</p> }
								{ s.gsc_unmatched && s.gsc_unmatched.length > 0 && <details><summary>{ __( 'Unmatched URLs', 'stalemender' ) }</summary><ul className="stalemender-muted">{ s.gsc_unmatched.map( ( u ) => <li key={ u }>{ u }</li> ) }</ul></details> }
							</>
						) : (
							<>
								<p className="description">{ __( 'Create a service account in Google Cloud (Search Console API enabled), download its JSON key and paste or upload it here. The key is stored encrypted and never leaves this site except to talk to Google.', 'stalemender' ) }</p>
								<input type="file" accept="application/json,.json" onChange={ onFile } />
								<TextareaControl label={ __( 'Service account JSON', 'stalemender' ) } value={ gscJson } onChange={ setGscJson } rows={ 6 } __nextHasNoMarginBottom />
								<p><Button variant="primary" disabled={ busy || ! gscJson.trim() } onClick={ uploadGsc }>{ __( 'Save credentials', 'stalemender' ) }</Button></p>
							</>
						) }
					</>
				) }
				{ tab === 'ai' && (
					<>
						<h2>{ __( 'AI refresh briefs', 'stalemender' ) }</h2>
						<p className="description">{ __( 'Off by default. None of your content is sent to a provider until you click “Generate brief” on a post and confirm the token estimate.', 'stalemender' ) }</p>
						<ToggleControl label={ __( 'Enable AI assist', 'stalemender' ) } checked={ !! s.ai_enabled } onChange={ ( v ) => set( 'ai_enabled', v ) } __nextHasNoMarginBottom />
						<SelectControl label={ __( 'Provider', 'stalemender' ) } value={ s.ai_provider } onChange={ ( v ) => set( 'ai_provider', v ) } options={ [ ...( s.ai_core_supported || s.ai_provider === 'wordpress' ? [ { label: __( 'WordPress AI (Settings → Connectors)', 'stalemender' ), value: 'wordpress' } ] : [] ), { label: __( 'OpenAI (your own key)', 'stalemender' ), value: 'openai' }, { label: __( 'Anthropic (your own key)', 'stalemender' ), value: 'anthropic' }, { label: __( 'Google Gemini (your own key)', 'stalemender' ), value: 'gemini' }, { label: __( 'OpenAI-compatible endpoint (your own key)', 'stalemender' ), value: 'compatible' } ] } __nextHasNoMarginBottom />
						{ s.ai_provider === 'wordpress' && ( s.ai_core_supported ? (
							<p className="description">{ __( 'Uses the AI provider connected under Settings → Connectors. WordPress picks the provider and model and keeps the API key; Stalemender stores no key for it.', 'stalemender' ) } <a href={ s.connectors_url }>{ __( 'Open Connectors', 'stalemender' ) }</a></p>
						) : (
							<Notice status="warning" isDismissible={ false }>{ __( 'This option needs WordPress 7.0 or later with AI features available. Choose a provider with your own key instead.', 'stalemender' ) }</Notice>
						) ) }
						{ s.ai_provider === 'compatible' && <TextControl label={ __( 'Base URL', 'stalemender' ) } value={ s.ai_base_url } onChange={ ( v ) => set( 'ai_base_url', v ) } placeholder="https://api.example.com/v1" __nextHasNoMarginBottom /> }
						{ s.ai_provider !== 'wordpress' && (
							<>
								<TextControl label={ __( 'Model (blank = provider default)', 'stalemender' ) } value={ s.ai_model } onChange={ ( v ) => set( 'ai_model', v ) } __nextHasNoMarginBottom />
								<TextControl type="password" label={ s.ai_key_hint ? sprintf( __( 'API key (saved, ends in %s) — enter a new one to replace', 'stalemender' ), s.ai_key_hint ) : __( 'API key', 'stalemender' ) } value={ aiKey } onChange={ setAiKey } autoComplete="off" __nextHasNoMarginBottom />
							</>
						) }
						{ s.ai_key_hint && <Button variant="link" isDestructive onClick={ () => save( { ai_key_clear: true } ) }>{ __( 'Remove saved key', 'stalemender' ) }</Button> }
					</>
				) }
				{ tab === 'digest' && (
					<>
						<h2>{ __( 'Weekly digest', 'stalemender' ) }</h2>
						<ToggleControl label={ __( 'Send a weekly email (Monday 08:00 site time)', 'stalemender' ) } checked={ !! s.digest_email } onChange={ ( v ) => set( 'digest_email', v ) } __nextHasNoMarginBottom />
						<TextControl label={ __( 'Recipients (comma separated, blank = admin email)', 'stalemender' ) } value={ s.digest_recipients } onChange={ ( v ) => set( 'digest_recipients', v ) } __nextHasNoMarginBottom />
					</>
				) }
				{ tab === 'advanced' && (
					<>
						<h2>{ __( 'Advanced', 'stalemender' ) }</h2>
						<TextControl type="number" label={ __( 'Batch size (posts per background job)', 'stalemender' ) } value={ s.batch_size } onChange={ ( v ) => set( 'batch_size', v ) } __nextHasNoMarginBottom />
						<ToggleControl label={ __( 'Auto-halve the batch when a job runs out of time', 'stalemender' ) } checked={ !! s.batch_auto } onChange={ ( v ) => set( 'batch_auto', v ) } __nextHasNoMarginBottom />
						<TextControl type="number" label={ __( 'Keep status history for (days)', 'stalemender' ) } value={ s.retention_days } onChange={ ( v ) => set( 'retention_days', v ) } __nextHasNoMarginBottom />
						<ToggleControl label={ __( 'Keep data when the plugin is uninstalled', 'stalemender' ) } checked={ !! s.keep_data } onChange={ ( v ) => set( 'keep_data', v ) } __nextHasNoMarginBottom />
					</>
				) }
				<p className="stalemender-save"><Button variant="primary" disabled={ busy } onClick={ () => save() }>{ __( 'Save settings', 'stalemender' ) }</Button></p>
			</div>
		</div>
	);
}
