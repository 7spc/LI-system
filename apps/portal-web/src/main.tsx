import React from 'react';
import { createRoot } from 'react-dom/client';
function App(){return <main style={{fontFamily:'system-ui',maxWidth:720,margin:'4rem auto',padding:24}}><h1>LI SYSTEM Portal</h1><p>Organization administrators, staff and patients will use this portal after role-scoped API and identity integration. No clinical data is enabled.</p></main>}
const root=document.getElementById('root');if(!root)throw Error('Missing root');createRoot(root).render(<React.StrictMode><App/></React.StrictMode>);
