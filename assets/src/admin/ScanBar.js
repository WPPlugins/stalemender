import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import data, { api, relative } from './api';

export default function ScanBar( { onDone } ) {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const timer = useRef();

	const load = async () => {
		try {
			const s = await api.get( '/scan' );
			setStatus( s );
			return s;
		} catch ( e ) {
			setError( e.message || 'Error' );
			return null;
		}
	};

	useEffect( () => {
		load();
		return () => clearTimeout( timer.current );
	}, [] );

	useEffect( () => {
		if ( ! status || ! status.running ) {
			return;
		}
		timer.current = setTimeout( async () => {
			// Drive a batch from the browser when no queue runner is picking it up.
			let s;
			if ( ! data.queueOk || status.pending ) {
				try {
					s = await api.post( '/scan/run-batch' );
					setStatus( s );
				} catch ( e ) {
					s = await load();
				}
			} else {
				s = await load();
			}
			if ( s && ! s.running && onDone ) {
				onDone( s );
			}
		}, 2000 );
		return () => clearTimeout( timer.current );
	}, [ status ] );

	const start = async () => {
		setError( '' );
		try {
			const s = await api.post( '/scan' );
			setStatus( s );
		} catch ( e ) {
			setError( e.message || 'Error' );
		}
	};

	const cancel = async () => {
		if ( ! status || ! status.scan ) {
			return;
		}
		try {
			const s = await api.del( '/scan/' + status.scan.id );
			setStatus( s );
			if ( onDone ) {
				onDone( s );
			}
		} catch ( e ) {
			setError( e.message || 'Error' );
		}
	};

	if ( ! status ) {
		return <div className="stalemender-scanbar">{ __( 'Loading…', 'stalemender' ) }</div>;
	}
	const scan = status.scan;
	const pct = status.total ? Math.round( ( status.done / status.total ) * 100 ) : 0;
	return (
		<div className="stalemender-scanbar">
			{ status.running ? (
				<>
					<div className="stalemender-scanbar__progress">
						<div className="stalemender-progress"><span style={ { width: pct + '%' } } /></div>
						<div className="stalemender-scanbar__meta">{ sprintf( __( 'Scoring %1$d of %2$d posts…', 'stalemender' ), status.done, status.total ) }</div>
					</div>
					<Button variant="secondary" isDestructive onClick={ cancel }>{ __( 'Cancel', 'stalemender' ) }</Button>
				</>
			) : (
				<>
					<div className="stalemender-scanbar__progress">
						<strong>{ scan ? sprintf( __( 'Last audit: %s', 'stalemender' ), scan.finished_at ? relative( scan.finished_at ) : scan.status ) : __( 'No audit yet.', 'stalemender' ) }</strong>
						{ scan && scan.status === 'done' && (
							<div className="stalemender-scanbar__meta">{ sprintf( __( '%1$d posts · average score %2$s', 'stalemender' ), scan.total, scan.avg_score ?? '–' ) }</div>
						) }
					</div>
					<Button variant="primary" onClick={ start }>{ scan ? __( 'Run audit again', 'stalemender' ) : __( 'Run first audit', 'stalemender' ) }</Button>
				</>
			) }
			{ status.outbound_blocked && <span className="stalemender-pill stalemender-pill--warning">{ __( 'Outbound HTTP blocked', 'stalemender' ) }</span> }
			{ error && <Notice status="error" isDismissible onRemove={ () => setError( '' ) }>{ error }</Notice> }
		</div>
	);
}
