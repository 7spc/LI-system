if ('BroadcastChannel' in window) {
    const channel = new BroadcastChannel('li-public-plan-changes');
    channel.postMessage('refresh');
    channel.close();
}
