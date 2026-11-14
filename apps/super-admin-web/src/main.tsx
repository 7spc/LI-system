import React from 'react';
import { createRoot } from 'react-dom/client';

function App() {
  return <main style={{maxWidth: 760, margin: '4rem auto', fontFamily: 'system-ui', padding: 24}}>
    <h1>LI SYSTEM — Platform Administration</h1>
    <p>This is a non-functional shell. Privileged operations are not available until reviewed authentication and API integration are implemented.</p>
  </main>;
}
const root = document.getElementById('root');
if (!root) throw new Error('Missing root element');
createRoot(root).render(<React.StrictMode><App /></React.StrictMode>);
