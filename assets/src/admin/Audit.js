import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { Button, CheckboxControl, SelectControl, Spinner, TextControl, Notice, Modal } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import data, { api, STATUSES, statusLabel } from './api';
import ScanBar from './ScanBar';
import Drawer from './Drawer';
import { ScoreBadge, Trend } from './Score';
import { ReviewDue, REVIEW_CHOICES, REVIEW_STATES, monthsLabel, reviewFilterLabel } from './Review';

const DEFAULT_FILTERS = { post_type: '', band: '', status: '', assignee: '', author: '', category: '', search: '', trend: '', modified_from: '', modified_to: '', review_state: '', orderby: 'score', order: 'ASC' };

function fromUrl() {
	const params = new URLSearchParams( window.location.search );
	const f = { ...DEFAULT_FILTERS };
	Object.keys( f ).forEach( ( k ) => {
		if ( params.has( k ) ) {
			f[ k ] = params.get( k );
		}
	} );
	return f;
}

const COLUMNS = [
	{ key: 'title', label: __( 'Title', 'stalemender' ), sortable: true },
	{ key: 'score', label: __( 'Score', 'stalemender' ), sortable: true },
	{ key: 'post_type', label: __( 'Type', 'stalemender' ), sortable: true },
	{ key: 'modified', label: __( 'Updated', 'stalemender' ), sortable: true },
	{ key: 'review_due', label: __( 'Review due', 'stalemender' ), sortable: true },
	{ key: 'word_count', label: __( 'Words', 'stalemender' ), sortable: true },
	{ key: 'inbound_links', label: __( 'Inbound', 'stalemender' ), sortable: true },
	{ key: 'mentions', label: __( 'Outdated', 'stalemender' ), sortable: true },
	{ key: 'trend', label: __( 'Clicks trend', 'stalemender' ), sortable: true },
	{ key: 'status', label: __( 'Status', 'stalemender' ), sortable: true },
	{ key: 'assignee', label: __( 'Assignee', 'stalemender' ), sortable: true },
];

export default function Audit() {
	const [ filters, setFilters ] = useState( fromUrl );
	const [ page, setPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( 50 );
	const [ rows, setRows ] = useState( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ loading, setLoading ] = useState( true );
	const [ meta, setMeta ] = useState( { post_types: [], users: [], categories: [], statuses: STATUSES, bands: {} } );
	const [ selected, setSelected ] = useState( [] );
	const [ open, setOpen ] = useState( () => {
		const p = new URLSearchParams( window.location.search ).get( 'post' );
		return p ? parseInt( p, 10 ) : null;
	} );
	const [ views, setViews ] = useState( [] );
	const [ saveViewOpen, setSaveViewOpen ] = useState( false );
	const [ viewName, setViewName ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const [ bulkStatus, setBulkStatus ] = useState( '' );
	const [ bulkAssignee, setBulkAssignee ] = useState( '' );
	const [ bulkReview, setBulkReview ] = useState( '' );

	const load = useCallback( async () => {
		setLoading( true );
		try {
			const res = await api.get( '/audit', { ...filters, page, per_page: perPage } );
			setRows( res.items );
			setTotal( res.total );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setLoading( false );
	}, [ filters, page, perPage ] );

	useEffect( () => {
		load();
	}, [ load ] );
	useEffect( () => {
		api.get( '/meta' ).then( setMeta );
		api.get( '/views' ).then( setViews );
	}, [] );

	const setFilter = ( key, value ) => {
		setPage( 1 );
		setSelected( [] );
		setFilters( ( f ) => ( { ...f, [ key ]: value } ) );
	};
	const sort = ( key ) => {
		setFilters( ( f ) => ( { ...f, orderby: key, order: f.orderby === key && f.order === 'ASC' ? 'DESC' : 'ASC' } ) );
	};
	const pages = Math.max( 1, Math.ceil( total / perPage ) );
	const allChecked = rows.length > 0 && rows.every( ( r ) => selected.includes( r.post_id ) );
	const toggleAll = () => setSelected( allChecked ? [] : rows.map( ( r ) => r.post_id ) );
	const toggle = ( id ) => setSelected( ( s ) => ( s.includes( id ) ? s.filter( ( x ) => x !== id ) : [ ...s, id ] ) );

	const bulk = async ( body ) => {
		try {
			const res = await api.post( '/bulk', { ids: selected, ...body } );
			setNotice( { status: 'success', text: sprintf( __( '%d posts updated.', 'stalemender' ), res.updated ) } );
			setSelected( [] );
			setBulkStatus( '' );
			setBulkAssignee( '' );
			setBulkReview( '' );
			load();
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
	};

	const saveView = async () => {
		const v = await api.post( '/views', { name: viewName || __( 'Untitled view', 'stalemender' ), filters } );
		setViews( ( list ) => [ ...list.filter( ( x ) => x.id !== v.id ), v ] );
		setSaveViewOpen( false );
		setViewName( '' );
	};
	const applyView = ( id ) => {
		const v = views.find( ( x ) => x.id === id );
		if ( v ) {
			setPage( 1 );
			setFilters( { ...DEFAULT_FILTERS, ...v.filters } );
		}
	};
	const deleteView = async ( id ) => {
		await api.del( '/views/' + id );
		setViews( ( list ) => list.filter( ( x ) => x.id !== id ) );
	};

	const activeFilters = useMemo( () => Object.entries( filters ).filter( ( [ k, v ] ) => v && ! [ 'orderby', 'order' ].includes( k ) ).length, [ filters ] );
	const userOptions = [ { label: __( 'Anyone', 'stalemender' ), value: '' }, ...meta.users.map( ( u ) => ( { label: u.name, value: String( u.id ) } ) ) ];

	return (
		<div className="stalemender-app">
			<div className="stalemender-header">
				<h1>{ __( 'Content audit', 'stalemender' ) }</h1>
				<div className="stalemender-header__actions">
					<Button variant="secondary" href={ api.exportUrl( filters ) }>{ __( 'Export CSV', 'stalemender' ) }</Button>
					<Button variant="tertiary" href={ data.adminUrl + 'admin.php?page=stalemender' }>{ __( 'Dashboard', 'stalemender' ) }</Button>
				</div>
			</div>
			<ScanBar onDone={ load } />
			{ notice && <Notice status={ notice.status } isDismissible onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }

			<div className="stalemender-toolbar">
				<TextControl placeholder={ __( 'Search titles…', 'stalemender' ) } value={ filters.search } onChange={ ( v ) => setFilter( 'search', v ) } __nextHasNoMarginBottom />
				<SelectControl value={ filters.post_type } onChange={ ( v ) => setFilter( 'post_type', v ) } options={ [ { label: __( 'All types', 'stalemender' ), value: '' }, ...meta.post_types.map( ( t ) => ( { label: t.label, value: t.slug } ) ) ] } __nextHasNoMarginBottom />
				<SelectControl value={ filters.band } onChange={ ( v ) => setFilter( 'band', v ) } options={ [ { label: __( 'All bands', 'stalemender' ), value: '' }, ...Object.entries( meta.bands ).map( ( [ k, l ] ) => ( { label: l, value: k } ) ) ] } __nextHasNoMarginBottom />
				<SelectControl value={ filters.status } onChange={ ( v ) => setFilter( 'status', v ) } options={ [ { label: __( 'Any status', 'stalemender' ), value: '' }, ...STATUSES.map( ( s ) => ( { label: statusLabel( s ), value: s } ) ) ] } __nextHasNoMarginBottom />
				<SelectControl value={ filters.assignee } onChange={ ( v ) => setFilter( 'assignee', v ) } options={ [ { label: __( 'Any assignee', 'stalemender' ), value: '' }, ...meta.users.map( ( u ) => ( { label: u.name, value: String( u.id ) } ) ) ] } __nextHasNoMarginBottom />
				<SelectControl value={ filters.author } onChange={ ( v ) => setFilter( 'author', v ) } options={ [ { label: __( 'Any author', 'stalemender' ), value: '' }, ...meta.users.map( ( u ) => ( { label: u.name, value: String( u.id ) } ) ) ] } __nextHasNoMarginBottom />
				{ meta.categories.length > 0 && <SelectControl value={ filters.category } onChange={ ( v ) => setFilter( 'category', v ) } options={ [ { label: __( 'Any category', 'stalemender' ), value: '' }, ...meta.categories.map( ( c ) => ( { label: c.name, value: String( c.id ) } ) ) ] } __nextHasNoMarginBottom /> }
				<SelectControl value={ filters.trend } onChange={ ( v ) => setFilter( 'trend', v ) } options={ [ { label: __( 'Any traffic', 'stalemender' ), value: '' }, { label: __( 'Decaying (−30%+)', 'stalemender' ), value: 'decaying' }, { label: __( 'Growing', 'stalemender' ), value: 'growing' }, { label: __( 'Has GSC data', 'stalemender' ), value: 'has_data' } ] } __nextHasNoMarginBottom />
				<SelectControl value={ filters.review_state } onChange={ ( v ) => setFilter( 'review_state', v ) } aria-label={ __( 'Review schedule', 'stalemender' ) } options={ [ { label: __( 'Any review date', 'stalemender' ), value: '' }, ...REVIEW_STATES.map( ( st ) => ( { label: reviewFilterLabel( st ), value: st } ) ) ] } __nextHasNoMarginBottom />
				<input type="date" className="stalemender-date" value={ filters.modified_from } onChange={ ( e ) => setFilter( 'modified_from', e.target.value ) } aria-label={ __( 'Modified from', 'stalemender' ) } />
				<input type="date" className="stalemender-date" value={ filters.modified_to } onChange={ ( e ) => setFilter( 'modified_to', e.target.value ) } aria-label={ __( 'Modified to', 'stalemender' ) } />
				{ activeFilters > 0 && <Button variant="link" onClick={ () => { setPage( 1 ); setFilters( { ...DEFAULT_FILTERS } ); } }>{ __( 'Clear', 'stalemender' ) }</Button> }
				<span className="stalemender-toolbar__spacer" />
				<SelectControl value="" onChange={ ( v ) => v && applyView( v ) } options={ [ { label: __( 'Saved views…', 'stalemender' ), value: '' }, ...views.map( ( v ) => ( { label: v.name, value: v.id } ) ) ] } __nextHasNoMarginBottom />
				<Button variant="tertiary" onClick={ () => setSaveViewOpen( true ) }>{ __( 'Save view', 'stalemender' ) }</Button>
			</div>
			{ views.length > 0 && (
				<div className="stalemender-views">
					{ views.map( ( v ) => (
						<span key={ v.id } className="stalemender-chip">
							<button type="button" onClick={ () => applyView( v.id ) }>{ v.name }</button>
							<button type="button" className="stalemender-chip__x" aria-label={ __( 'Delete view', 'stalemender' ) } onClick={ () => deleteView( v.id ) }>×</button>
						</span>
					) ) }
				</div>
			) }

			{ selected.length > 0 && (
				<div className="stalemender-bulk">
					<strong>{ sprintf( __( '%d selected', 'stalemender' ), selected.length ) }</strong>
					<SelectControl value={ bulkStatus } onChange={ setBulkStatus } options={ [ { label: __( 'Set status…', 'stalemender' ), value: '' }, ...STATUSES.map( ( s ) => ( { label: statusLabel( s ), value: s } ) ) ] } __nextHasNoMarginBottom />
					<SelectControl value={ bulkAssignee } onChange={ setBulkAssignee } options={ [ { label: __( 'Assign to…', 'stalemender' ), value: '' }, ...userOptions ] } __nextHasNoMarginBottom />
					<SelectControl value={ bulkReview } onChange={ setBulkReview } aria-label={ __( 'Set review schedule', 'stalemender' ) } options={ [ { label: __( 'Review schedule…', 'stalemender' ), value: '' }, { label: __( 'Site default', 'stalemender' ), value: 'default' }, ...REVIEW_CHOICES.map( ( m ) => ( { label: monthsLabel( m ), value: String( m ) } ) ), { label: __( 'Never', 'stalemender' ), value: 'never' } ] } __nextHasNoMarginBottom />
					<Button variant="primary" disabled={ ! bulkStatus && ! bulkAssignee && ! bulkReview } onClick={ () => bulk( { ...( bulkStatus ? { status: bulkStatus } : {} ), ...( bulkAssignee ? { assignee: parseInt( bulkAssignee, 10 ) } : {} ), ...( bulkReview ? { review_months: bulkReview } : {} ) } ) }>{ __( 'Apply', 'stalemender' ) }</Button>
					<Button variant="secondary" onClick={ () => bulk( { reviewed: true } ) }>{ __( 'Mark reviewed', 'stalemender' ) }</Button>
					<Button variant="link" onClick={ () => setSelected( [] ) }>{ __( 'Clear selection', 'stalemender' ) }</Button>
				</div>
			) }

			<table className="stalemender-table">
				<thead>
					<tr>
						<th className="stalemender-col-check"><input type="checkbox" checked={ allChecked } onChange={ toggleAll } aria-label={ __( 'Select all', 'stalemender' ) } /></th>
						{ COLUMNS.map( ( c ) => (
							<th key={ c.key } className={ 'stalemender-col-' + c.key }>
								{ c.sortable ? <button type="button" className={ 'stalemender-sort' + ( filters.orderby === c.key ? ' is-active is-' + filters.order.toLowerCase() : '' ) } onClick={ () => sort( c.key ) }>{ c.label }</button> : c.label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ loading && rows.length === 0 && <tr><td colSpan={ COLUMNS.length + 1 }><Spinner /></td></tr> }
					{ ! loading && rows.length === 0 && <tr><td colSpan={ COLUMNS.length + 1 } className="stalemender-empty-cell">{ total === 0 && activeFilters === 0 ? __( 'No posts scored yet. Run an audit above.', 'stalemender' ) : __( 'No posts match these filters.', 'stalemender' ) }</td></tr> }
					{ rows.map( ( r ) => (
						<tr key={ r.post_id } className={ selected.includes( r.post_id ) ? 'is-selected' : '' }>
							<td><input type="checkbox" checked={ selected.includes( r.post_id ) } onChange={ () => toggle( r.post_id ) } aria-label={ r.post_title } /></td>
							<td className="stalemender-col-title">
								<button type="button" className="stalemender-link" onClick={ () => setOpen( r.post_id ) }>{ r.post_title || __( '(no title)', 'stalemender' ) }</button>
								<div className="stalemender-muted">{ r.reasons.join( ' · ' ) }</div>
							</td>
							<td><ScoreBadge score={ r.score } band={ r.band } /></td>
							<td>{ r.post_type_label }</td>
							<td title={ r.post_modified_gmt }>{ r.modified_human }</td>
							<td className="stalemender-col-review_due"><ReviewDue due={ r.review_due } state={ r.review_state } days={ r.review_days } /></td>
							<td>{ r.word_count }</td>
							<td>{ r.inbound_links === 0 ? <span className="stalemender-pill stalemender-pill--warning">0</span> : r.inbound_links }</td>
							<td>{ r.outdated_mentions > 0 ? <span className="stalemender-pill stalemender-pill--warning">{ r.outdated_mentions }</span> : '—' }</td>
							<td><Trend value={ r.trend_pct } /></td>
							<td>{ r.status === 'none' ? <span className="stalemender-muted">—</span> : <span className={ 'stalemender-pill stalemender-pill--' + r.status }>{ statusLabel( r.status ) }</span> }</td>
							<td>{ r.assignee_name || <span className="stalemender-muted">—</span> }</td>
						</tr>
					) ) }
				</tbody>
			</table>
			<div className="stalemender-pagination">
				<span>{ sprintf( __( '%d posts', 'stalemender' ), total ) }</span>
				<SelectControl value={ String( perPage ) } onChange={ ( v ) => { setPerPage( parseInt( v, 10 ) ); setPage( 1 ); } } options={ [ 25, 50, 100, 200 ].map( ( n ) => ( { label: sprintf( __( '%d per page', 'stalemender' ), n ), value: String( n ) } ) ) } __nextHasNoMarginBottom />
				<Button variant="secondary" disabled={ page <= 1 } onClick={ () => setPage( page - 1 ) }>‹</Button>
				<span>{ sprintf( __( '%1$d / %2$d', 'stalemender' ), page, pages ) }</span>
				<Button variant="secondary" disabled={ page >= pages } onClick={ () => setPage( page + 1 ) }>›</Button>
			</div>

			{ open && <Drawer postId={ open } users={ meta.users } aiEnabled={ meta.ai_enabled } onClose={ () => setOpen( null ) } onChange={ load } /> }
			{ saveViewOpen && (
				<Modal title={ __( 'Save this view', 'stalemender' ) } onRequestClose={ () => setSaveViewOpen( false ) }>
					<TextControl label={ __( 'Name', 'stalemender' ) } value={ viewName } onChange={ setViewName } __nextHasNoMarginBottom />
					<p><Button variant="primary" onClick={ saveView }>{ __( 'Save', 'stalemender' ) }</Button></p>
				</Modal>
			) }
		</div>
	);
}
