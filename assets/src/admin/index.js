import { createRoot, render } from '@wordpress/element';
import Dashboard from './Dashboard';
import Audit from './Audit';
import Settings from './Settings';

const mount = document.getElementById( 'stalemender-app' );
if ( mount ) {
	const screen = mount.dataset.screen;
	const App = screen === 'audit' ? Audit : screen === 'settings' ? Settings : Dashboard;
	if ( createRoot ) {
		createRoot( mount ).render( <App /> );
	} else {
		render( <App />, mount );
	}
}
