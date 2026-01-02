// =======================================================
// === Cloud Billiards - Node.js Timer Service =========
// =======================================================

import { createServer } from 'http';
import { WebSocketServer } from 'ws';
import fetch from 'node-fetch'; 
import { URL, fileURLToPath } from 'url'; 
import { promises as fs } from 'fs'; 
import process from 'process'; 
import path from 'path'; 

// --- PATH SETUP ---
const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

// --- CONFIGURATION ---
const HTTP_PORT = 8080; 
const WS_PORT = 8081; 
// Adjust this if your PHP is hosted elsewhere
const PHP_API_URL = "http://127.0.0.1/clouds/api.php"; 
const BACKUP_FILE = path.join(__dirname, 'timer_backup.json'); 

const SECONDS_PER_HOUR = 3600; 
const TEN_MINUTES_SECONDS = 600; 
const NTP_TIMEZONE_OFFSET_SECONDS = 28800; // GMT+8

// --- GLOBAL STATE ---
let activeTimers = [];
let nextTimerId = 0;
let lastFinishedSession = {}; 
let stateChanged = false;
let globalAutoStart = true; 

// User Tracking
let connectedUsers = new Set(); 

// Log Store
let serverLogs = [];
const MAX_LOGS = 50;

let tableProjections = { "V3": 0, "Maxima": 0, "V2": 0 };

let globalRates = {
    afternoon_rate: 100,
    night_rate: 120,
    graveyard_rate: 150,
    graveyard_rate_2: 200
}; 

// --- HELPER FUNCTIONS ---
const findTimerById = (id) => activeTimers.find(t => t.id === id) || null; 
const time = () => Math.floor(Date.now() / 1000); 

const getLogTimestamp = () => {
    const now = new Date();
    const dateStr = [String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0'), now.getFullYear()].join('/');
    const timeStr = [String(now.getHours()).padStart(2, '0'), String(now.getMinutes()).padStart(2, '0'), String(now.getSeconds()).padStart(2, '0')].join(':');
    return `[${dateStr} ${timeStr}]`;
};

function log(message) {
    const logMsg = `${getLogTimestamp()} ${message}`;
    console.log(logMsg);
    serverLogs.unshift(logMsg); 
    if (serverLogs.length > MAX_LOGS) serverLogs.pop(); 
}

const formatAMPM = (timestamp) => {
    if (!timestamp || timestamp < 1000) return "--:--"; 
    const date = new Date((timestamp + NTP_TIMEZONE_OFFSET_SECONDS) * 1000);
    return date.toLocaleTimeString('en-US', { timeZone: 'UTC', hour: '2-digit', minute: '2-digit', hour12: true });
}; 

const formatHHMM = (timestamp) => {
    if (!timestamp || timestamp < 1000) return ""; 
    const date = new Date((timestamp + NTP_TIMEZONE_OFFSET_SECONDS) * 1000);
    const hours = String(date.getUTCHours()).padStart(2, '0');
    const minutes = String(date.getUTCMinutes()).padStart(2, '0');
    return `${hours}:${minutes}`;
}; 

const getCurrentRate = (timestamp) => {
    const date = new Date((timestamp + NTP_TIMEZONE_OFFSET_SECONDS) * 1000);
    const hour = date.getUTCHours();
    const min = date.getUTCMinutes();
    
    if ((hour >= 1 && hour < 9) || (hour === 9 && min < 30)) return globalRates.graveyard_rate_2;
    else if (hour >= 10 && hour < 15) return globalRates.afternoon_rate;
    else if (hour === 9 && min >= 30) return globalRates.afternoon_rate; 
    else if (hour >= 15 && hour < 23) return globalRates.night_rate;
    else if (hour === 23 || hour === 0) return globalRates.graveyard_rate;
    else return globalRates.afternoon_rate; 
};

const calculateBillForRange = (start, end) => {
    if (end <= start) return 0; 
    const durationSeconds = end - start;
    let totalHours = Math.ceil(durationSeconds / SECONDS_PER_HOUR); 
    if (totalHours === 0 && durationSeconds > 0) totalHours = 1;
    if (totalHours === 0) return 0; 
    let totalBill = 0;
    let currentTimestamp = start;
    for (let i = 0; i < totalHours; i++) { 
        totalBill += getCurrentRate(currentTimestamp);
        currentTimestamp += SECONDS_PER_HOUR;
    }
    return totalBill;
}; 

// --- PHP & BACKUP ---
async function fetchRatesFromPHP() {
    try {
        const response = await fetch(`${PHP_API_URL}?action=getRates`); 
        if(!response.ok) throw new Error(response.status);
        const data = await response.json();
        if (data.success && data.rates) {
            globalRates.afternoon_rate = data.rates.afternoon_rate; 
            globalRates.night_rate = data.rates.night_rate; 
            globalRates.graveyard_rate = data.rates.graveyard_rate; 
            globalRates.graveyard_rate_2 = data.rates.graveyard_rate_2; 
        }
    } catch (e) { console.error("Rate fetch error:", e.message); }
} 

async function saveFinishedSessionToPHP(sessionData) {
    try {
        await fetch(`${PHP_API_URL}?action=addRecord`, { 
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(sessionData)
        });
        log(`✅ Data saved: ${sessionData.tableName} (Bill: ${sessionData.bill})`);
    } catch (e) { throw new Error(`Save error: ${e.message}`); }
} 

// --- WEBSOCKET SERVER ---
const wss = new WebSocketServer({ port: WS_PORT });

wss.on('connection', ws => { 
    ws.on('message', (message) => {
        try {
            const data = JSON.parse(message);
            if (data.type === 'REGISTER_USER') {
                if (data.username) {
                    ws.username = data.username; 
                    connectedUsers.add(data.username);
                    console.log(`User Logged In: ${data.username}`);
                    broadcastUpdate(); 
                }
            }
        } catch(e) {}
    });

    ws.on('close', () => { 
        if (ws.username) {
            connectedUsers.delete(ws.username);
            console.log(`User Disconnected: ${ws.username}`);
            broadcastUpdate();
        }
    }); 
}); 

function broadcastUpdate() {
    const msg = JSON.stringify({ type: 'update' });
    wss.clients.forEach(client => { if (client.readyState === client.OPEN) client.send(msg); });
} 

function broadcastEvent(type, payload = {}) {
    const msg = JSON.stringify({ type, payload });
    wss.clients.forEach(client => { if (client.readyState === client.OPEN) client.send(msg); });
}

async function saveBackup() {
    try {
        const backupData = { timers: activeTimers, autoStart: globalAutoStart };
        await fs.writeFile(BACKUP_FILE, JSON.stringify(backupData, null, 2), 'utf8');
    } catch (e) { console.error('Backup error:', e.message); }
}

async function loadBackup() {
    try {
        const data = await fs.readFile(BACKUP_FILE, 'utf8');
        const parsed = JSON.parse(data);
        
        let timers = [];
        let autoStart = true;

        if (Array.isArray(parsed)) {
            timers = parsed;
        } else if (parsed.timers && Array.isArray(parsed.timers)) {
            timers = parsed.timers;
            autoStart = parsed.autoStart !== undefined ? parsed.autoStart : true;
        }

        // === SAFEGUARD: Add missing properties to old backups ===
        timers.forEach(t => {
            if (t.isUnpaid === undefined) t.isUnpaid = false;
        });

        return { timers, autoStart };
    } catch (e) { return { timers: null, autoStart: true }; }
}

// --- MAIN TIMER LOOP ---
async function mainTimerLoop() {
    let timersUpdated = false;
    const now = time();
    const tables = ["V3", "Maxima", "V2"];
    
    // 1. State Calculation
    for (const table of tables) {
        const queue = activeTimers.filter(t => t.tableName === table && (t.totalSeconds > 0 || t.isRunning)).sort((a, b) => a.id - b.id); 
        const playingTimer = queue.find(t => t.isRunning); 
        let cumulativeEndTime = now;
        let lastEndTimeForColumn = 0;

        if (playingTimer) {
            playingTimer.status = "Playing"; 
            playingTimer.projectedStartTime = 0; 
            cumulativeEndTime = now + playingTimer.totalSeconds; 
            lastEndTimeForColumn = cumulativeEndTime;
            queue.forEach(timer => {
                if (timer !== playingTimer) {
                    timer.status = "Waiting"; 
                    timer.projectedStartTime = cumulativeEndTime; 
                    if (cumulativeEndTime > 0) cumulativeEndTime += timer.totalSeconds; 
                    lastEndTimeForColumn = cumulativeEndTime;
                }
            });
        } else if (queue.length > 0) {
            const firstReservation = queue.find(t => t.sessionEndTimestamp > 0);
            if (firstReservation) {
                if (firstReservation.sessionStartTimestamp > now) firstReservation.status = "Waiting";
                else if (firstReservation.status !== "Paused") firstReservation.status = "Idle"; 
                
                firstReservation.projectedStartTime = firstReservation.sessionStartTimestamp;
                cumulativeEndTime = (firstReservation.projectedStartTime > 0) ? (firstReservation.projectedStartTime + firstReservation.totalSeconds) : 0;
                lastEndTimeForColumn = cumulativeEndTime;
                
                queue.forEach(timer => {
                    if (timer !== firstReservation) {
                        timer.status = "Waiting";
                        timer.projectedStartTime = (cumulativeEndTime > 0) ? cumulativeEndTime : 0;
                        if (cumulativeEndTime > 0) cumulativeEndTime += timer.totalSeconds;
                        lastEndTimeForColumn = cumulativeEndTime;
                    }
                });
            } else {
                queue.forEach(timer => {
                    if (timer.status !== "Paused") {
                        timer.status = "Idle";
                        if(timer.sessionEndTimestamp === 0 && !timer.isRunning) timer.sessionStartTimestamp = 0;
                    }
                    timer.projectedStartTime = 0; 
                });
                lastEndTimeForColumn = 0;
            }
        }
        
        activeTimers.forEach(t => {
            if (t.tableName === table && t.totalSeconds <= 0 && !t.isRunning) {
                if (!queue.some(qt => qt.id === t.id)) { t.status = "Idle"; t.projectedStartTime = 0; }
            }
        });
        tableProjections[table] = lastEndTimeForColumn;
    }

    // 2. Execution
    for (let i = activeTimers.length - 1; i >= 0; i--) {
        const timer = activeTimers[i];
        
        if (globalAutoStart && 
            timer.tableName !== "Floating" &&
            !timer.isRunning &&
            timer.sessionStartTimestamp > 0 &&
            timer.sessionEndTimestamp > 0 &&
            timer.sessionStartTimestamp <= now &&
            timer.status !== "Paused")
        {
            const anotherRunning = activeTimers.some(other => other.tableName === timer.tableName && other.isRunning && other.id !== timer.id); 
            if (!anotherRunning) {
                const remaining = timer.sessionEndTimestamp - now; 
                timer.totalSeconds = (remaining > 0) ? remaining : 0; 
                timer.isRunning = true; 
                timer.status = "Playing"; 
                timersUpdated = true;
                log(`▶️ Auto-Started Timer for ${timer.tableName} (ID: ${timer.id})`);
            }
        }

        if (timer.isRunning && timer.totalSeconds > 0) {
            const isReservation = timer.sessionEndTimestamp > 0;
            if (isReservation) {
                const remaining = timer.sessionEndTimestamp - now;
                if (timer.totalSeconds > TEN_MINUTES_SECONDS && remaining <= TEN_MINUTES_SECONDS) {
                    broadcastEvent('TIMER_WARNING', { tableName: timer.tableName });
                }
                timer.totalSeconds = (remaining > 0) ? remaining : 0;
            } else {
                timer.totalSeconds--; 
                if (timer.totalSeconds === TEN_MINUTES_SECONDS) {
                    broadcastEvent('TIMER_WARNING', { tableName: timer.tableName });
                }
            }
            timersUpdated = true;

            if (timer.totalSeconds === 0) {
                timer.isRunning = false;
                let endTime = now; 
                let startTime = timer.sessionStartTimestamp;
                const isReservation = timer.sessionEndTimestamp > 0;
                let finalHours = 0;
                let finalBill = 0;

                if (!isReservation && timer.addedHours > 0) {
                    finalHours = timer.addedHours; 
                    finalBill = timer.finalBill;    
                    if (startTime <= 0) startTime = now - (finalHours * SECONDS_PER_HOUR);
                    endTime = startTime + (finalHours * SECONDS_PER_HOUR);
                } else if (isReservation) {
                    finalHours = timer.addedHours; 
                    finalBill = timer.finalBill;    
                    endTime = timer.sessionEndTimestamp;
                } else {
                    let actualPlayedSeconds = 0;
                    if (startTime > 0 && startTime < endTime) actualPlayedSeconds = endTime - startTime;
                    if (actualPlayedSeconds < 0) actualPlayedSeconds = 0;
                    finalHours = Math.ceil(actualPlayedSeconds / SECONDS_PER_HOUR);
                    if (startTime > 0 && endTime > startTime) finalBill = calculateBillForRange(startTime, endTime);
                }

                if (timer.addedHours === 0) {
                    if (finalHours === 0 && (startTime > 0)) finalHours = 1;
                    if (finalBill <= 0 && finalHours > 0) finalBill = getCurrentRate(startTime > 0 ? startTime : endTime);
                }

                const sessionToSave = {
                    id: timer.id, tableName: timer.tableName, bill: finalBill, startTime: formatAMPM(startTime),
                    endTime: formatAMPM(endTime), hours: finalHours, paymentMethod: timer.paymentMethod,
                    cashAmount: timer.cashAmount, gcashAmount: timer.gcashAmount
                }; 

                try {
                    await saveFinishedSessionToPHP(sessionToSave);
                    lastFinishedSession = { ...sessionToSave, newFinish: true };
                    
                    broadcastEvent('TIMER_FINISHED', { 
                        tableName: sessionToSave.tableName, 
                        bill: sessionToSave.bill, 
                        id: sessionToSave.id 
                    });

                    if (isReservation) {
                        timer.sessionStartTimestamp = 0; timer.sessionEndTimestamp = 0; timer.status = "Idle"; stateChanged = true;
                    } else {
                        activeTimers.splice(i, 1); 
                    }
                } catch (e) { console.error(`Save Failed: ${e.message}`); }
            }
        }
    }

    if (timersUpdated || stateChanged) {
        broadcastUpdate();
        stateChanged = false;
    }
}

// --- API ---
const httpServer = createServer((req, res) => {
    res.setHeader('Access-Control-Allow-Origin', '*'); 
    res.setHeader('Access-Control-Allow-Methods', 'GET, OPTIONS'); 
    res.setHeader('Access-Control-Allow-Headers', 'Content-Type'); 
    if (req.method === 'OPTIONS') { res.writeHead(200); res.end(); return; } 

    const reqUrl = new URL(req.url, `http://${req.headers.host}`);
    const pathname = reqUrl.pathname;
    const params = reqUrl.searchParams;
    const send = (code, type, content) => { res.writeHead(code, { 'Content-Type': type }); res.end(content); };

    try {
        switch (pathname) {
            case '/status': {
                const now = time();
                const responseJson = {
                    tableEndTimes: {}, 
                    activeTimers: [], 
                    lastFinished: { ...lastFinishedSession },
                    autoStart: globalAutoStart, 
                    afternoonRate: globalRates.afternoon_rate, 
                    nightRate: globalRates.night_rate, 
                    graveyardRate: globalRates.graveyard_rate, 
                    graveyardRate2: globalRates.graveyard_rate_2,
                    onlineUsers: Array.from(connectedUsers) 
                };
                if (lastFinishedSession.newFinish) lastFinishedSession.newFinish = false;
                const tables = ["V3", "Maxima", "V2"];
                for (const table of tables) responseJson.tableEndTimes[table] = formatAMPM(tableProjections[table]);
                
                responseJson.activeTimers = activeTimers.map(timer => {
                    let billToShow = 0;
                    if (timer.finalBill > 0) billToShow = timer.finalBill;
                    else if (timer.totalSeconds > 0) {
                        let pseudoStartTime = (timer.sessionStartTimestamp > 0) ? timer.sessionStartTimestamp : (timer.projectedStartTime > 0 ? timer.projectedStartTime : now);
                        let pseudoEndTime = pseudoStartTime + timer.totalSeconds; 
                        billToShow = calculateBillForRange(pseudoStartTime, pseudoEndTime); 
                    }
                    
                    let displayStartTime = 0; let displayEndTime = 0;
                    const isReservation = timer.sessionEndTimestamp > 0; 

                    if (isReservation) { displayStartTime = timer.sessionStartTimestamp; displayEndTime = timer.sessionEndTimestamp; } 
                    else if (timer.tableName === "Floating" && timer.sessionStartTimestamp === 0) {} 
                    else if (['Playing', 'Paused'].includes(timer.status)) { displayStartTime = timer.sessionStartTimestamp; displayEndTime = now + timer.totalSeconds; } 
                    else if (timer.status === "Waiting" && timer.projectedStartTime > 0) { displayStartTime = timer.projectedStartTime; displayEndTime = displayStartTime + timer.totalSeconds; } 
                    else if (timer.status === "Idle" && timer.addedHours > 0) {
                        if (timer.sessionStartTimestamp > 0) { displayStartTime = timer.sessionStartTimestamp; displayEndTime = timer.sessionStartTimestamp + timer.totalSeconds; } 
                        else { displayStartTime = now; displayEndTime = now + timer.totalSeconds; }
                    }

                    let canAddTime = true;
                    if (timer.status !== "Idle" || timer.addedHours > 0 || timer.tableName === "Floating") { 
                        if (activeTimers.some(other => other.tableName === timer.tableName && other.id > timer.id && other.totalSeconds > 0)) canAddTime = false;
                    }
                    if (timer.addedHours >= 24 || timer.tableName === "Floating") canAddTime = false;

                    return {
                        ...timer, finalBill: billToShow, startTime: formatAMPM(displayStartTime), endTime: formatAMPM(displayEndTime),
                        rawStartTime: formatHHMM(displayStartTime), rawEndTime: formatHHMM(displayEndTime), projectedStartTime: formatAMPM(timer.projectedStartTime), canAddTime: canAddTime
                    };
                });
                send(200, 'application/json', JSON.stringify(responseJson));
                break;
            }
            case '/logs': { 
                send(200, 'application/json', JSON.stringify({ logs: serverLogs }));
                break;
            }
            case '/setAutoStart': { globalAutoStart = params.get('enabled') === 'true'; stateChanged = true; send(200, 'text/plain', 'OK'); break; }
            case '/billBreakdown': {
                const id = parseInt(params.get('id'), 10);
                const ts = findTimerById(id);
                if (!ts) return send(404, 'text/plain', 'Not found');
                const now = time();
                let totalBill = 0.0, totalHours = 0.0;
                if (ts.sessionStartTimestamp > 0 && ts.isRunning) {
                    totalBill = calculateBillForRange(ts.sessionStartTimestamp, now);
                    totalHours = Math.max(1, Math.ceil((now - ts.sessionStartTimestamp) / SECONDS_PER_HOUR));
                } else if (ts.sessionEndTimestamp > 0) {
                    totalBill = ts.finalBill; totalHours = ts.addedHours;
                } else {
                    const pseudoStart = (ts.projectedStartTime > 0) ? ts.projectedStartTime : now;
                    totalBill = calculateBillForRange(pseudoStart, pseudoStart + ts.totalSeconds);
                    totalHours = Math.max(1, Math.ceil(ts.totalSeconds / SECONDS_PER_HOUR));
                }
                let endTimeStr = "N/A";
                if (ts.sessionEndTimestamp > 0) endTimeStr = formatAMPM(ts.sessionEndTimestamp);
                else if (ts.totalSeconds > 0 && ['Playing', 'Paused'].includes(ts.status)) endTimeStr = formatAMPM(now + ts.totalSeconds);
                else if (ts.projectedStartTime > 0) endTimeStr = formatAMPM(ts.projectedStartTime + ts.totalSeconds);
                else endTimeStr = formatAMPM(ts.sessionStartTimestamp + ts.totalSeconds);

                send(200, 'application/json', JSON.stringify({
                    startTime: formatAMPM(ts.sessionStartTimestamp), projectedEndTime: endTimeStr, totalHours, paymentMethod: ts.paymentMethod, total: totalBill, cashAmount: ts.cashAmount, gcashAmount: ts.gcashAmount
                }));
                break;
            }
            case '/addTimer': {
                const table = params.get('table');
                if (table && ["V3", "Maxima", "V2"].includes(table)) {
                    const id = nextTimerId++;
                    // NEW: isUnpaid default false
                    activeTimers.push({ id: id, tableName: table, customerName: "Walk-in", totalSeconds: 0, addedHours: 0, isRunning: false, sessionStartTimestamp: 0, sessionEndTimestamp: 0, rate: getCurrentRate(time()), finalBill: 0, paymentMethod: "Cash", status: "Idle", projectedStartTime: 0, cashAmount: 0, gcashAmount: 0, isUnpaid: false });
                    stateChanged = true; 
                    log(`🆕 Created new timer for ${table} (ID: ${id})`);
                    send(200, 'text/plain', 'OK');
                } else send(400, 'text/plain', 'Bad table');
                break;
            }
            case '/endSession': {
                const id = parseInt(params.get('id'), 10); const timer = findTimerById(id);
                if (timer) { timer.totalSeconds = 1; timer.isRunning = true; stateChanged = true; send(200, 'text/plain', 'OK'); } else send(400, 'text/plain', 'No id');
                break;
            }
            case '/removeTimer': {
                const id = parseInt(params.get('id'), 10); const idx = activeTimers.findIndex(t => t.id === id);
                if (idx === -1) send(404, 'text/plain', 'Not found'); else if (activeTimers[idx].isRunning) send(403, 'text/plain', 'Running');
                else { activeTimers.splice(idx, 1); stateChanged = true; send(200, 'text/plain', 'OK'); }
                break;
            }
            case '/addHour': {
                const id = parseInt(params.get('id'), 10); 
                // NEW: Get Unpaid param
                const isUnpaid = params.get('unpaid') === 'true';
                const t = findTimerById(id);
                
                if (t && t.addedHours < 24) {
                    if (t.sessionStartTimestamp === 0) { t.sessionStartTimestamp = time(); t.rate = getCurrentRate(t.sessionStartTimestamp); }
                    t.addedHours++; t.totalSeconds += SECONDS_PER_HOUR;
                    t.finalBill = calculateBillForRange(t.sessionStartTimestamp, t.sessionStartTimestamp + t.totalSeconds);
                    if (t.sessionEndTimestamp > 0 && t.isRunning) t.sessionEndTimestamp += SECONDS_PER_HOUR;
                    
                    // Update unpaid status
                    t.isUnpaid = isUnpaid;

                    stateChanged = true; 
                    log(`➕ Added 1 Hour to ${t.tableName} (Unpaid: ${isUnpaid})`);
                    send(200, 'text/plain', 'OK');
                } else send(400, 'text/plain', 'Error');
                break;
            }
            case '/addMinutes': {
                const id = parseInt(params.get('id'), 10);
                const minutes = parseInt(params.get('minutes'), 10);
                // NEW: Get Unpaid param
                const isUnpaid = params.get('unpaid') === 'true';
                const t = findTimerById(id);
                
                if (t && !isNaN(minutes)) {
                    if (t.tableName === "Floating") return send(403, 'text/plain', 'Cannot adjust this timer');
                    const secondsToAdd = minutes * 60;
                    if (secondsToAdd > 0) {
                        let canAddTime = true;
                        if (t.addedHours >= 24) canAddTime = false;
                        if (activeTimers.some(other => other.tableName === t.tableName && other.id > t.id && other.totalSeconds > 0)) canAddTime = false;
                        if (!canAddTime) return send(403, 'text/plain', 'Timer waiting on this table');
                    }
                    if (t.sessionStartTimestamp === 0 && secondsToAdd > 0) { t.sessionStartTimestamp = time(); t.rate = getCurrentRate(t.sessionStartTimestamp); }
                    t.totalSeconds = Math.max(0, t.totalSeconds + secondsToAdd);
                    t.finalBill = calculateBillForRange(t.sessionStartTimestamp, t.sessionStartTimestamp + t.totalSeconds);
                    t.addedHours = Math.ceil(t.totalSeconds / SECONDS_PER_HOUR);
                    
                    // Update unpaid status
                    t.isUnpaid = isUnpaid;

                    stateChanged = true; 
                    log(`➕ Added ${minutes} Minutes to ${t.tableName} (Unpaid: ${isUnpaid})`);
                    send(200, 'text/plain', 'OK');
                } else send(400, 'text/plain', 'Missing params');
                break;
            }
            case '/startPause': {
                const id = parseInt(params.get('id'), 10);
                const t = findTimerById(id);
                if (t && t.totalSeconds > 0) {
                    if (!t.isRunning) {
                        const anotherRunning = activeTimers.some(o => o.tableName === t.tableName && o.isRunning && o.id !== t.id);
                        if (anotherRunning) return send(200, 'text/plain', 'Another timer running');
                    }
                    t.isRunning = !t.isRunning;
                    if (t.isRunning) { 
                        t.status = "Playing"; 
                        if (t.status === "Idle" || t.sessionStartTimestamp === 0) { 
                            t.sessionStartTimestamp = time(); 
                            t.rate = getCurrentRate(t.sessionStartTimestamp); 
                            t.finalBill = calculateBillForRange(t.sessionStartTimestamp, t.sessionStartTimestamp + t.totalSeconds);
                        }
                        log(`▶️ Timer Started for ${t.tableName} (ID: ${id})`);
                    } else {
                        t.status = "Paused";
                    }
                    stateChanged = true; send(200, 'text/plain', 'OK');
                } else send(400, 'text/plain', 'Error');
                break;
            }
            case '/setPayment': {
                const id = parseInt(params.get('id'), 10); const p = params.get('payment'); const t = findTimerById(id);
                if (!t || t.isRunning) return send(403, 'text/plain', 'Error');
                t.paymentMethod = p; 
                if(p==='Mix') { t.cashAmount = parseFloat(params.get('cashAmount'))||0; t.gcashAmount = parseFloat(params.get('gcashAmount'))||0; }
                else { t.cashAmount = 0; t.gcashAmount = 0; }
                stateChanged = true; send(200, 'text/plain', 'OK');
                break;
            }
            case '/setRates': {
                const a = parseInt(params.get('afternoon'), 10); const n = parseInt(params.get('night'), 10); const g = parseInt(params.get('graveyard'), 10); const g2 = parseInt(params.get('graveyard2'), 10);
                if (a > 0 && n > 0 && g > 0 && g2 > 0) { globalRates = { afternoon_rate: a, night_rate: n, graveyard_rate: g, graveyard_rate_2: g2 }; stateChanged = true; send(200, 'text/plain', 'OK'); } 
                else send(400, 'text/plain', 'Error');
                break;
            }
            case '/addFloatingReservation': {
                const now = time();
                const id = nextTimerId++;
                activeTimers.push({ id: id, tableName: "Floating", customerName: "Walk-in", totalSeconds: 3600, addedHours: 1, isRunning: false, sessionStartTimestamp: 0, sessionEndTimestamp: 0, rate: getCurrentRate(now), finalBill: getCurrentRate(now), paymentMethod: "Cash", status: "Idle", projectedStartTime: 0, cashAmount: 0, gcashAmount: 0, isUnpaid: false });
                stateChanged = true;
                log(`🆕 Added floating reservation (ID: ${id})`);
                send(200, 'text/plain', 'OK');
                break;
            }
            case '/setReservation': {
                const id = parseInt(params.get('id'), 10); const startStr = params.get('start'); const hours = parseInt(params.get('hours'), 10);
                const t = findTimerById(id);
                if (!t || !startStr || !hours) return send(400, 'text/plain', 'Bad Request');
                if (t.isRunning) return send(403, 'text/plain', 'Running');
                
                const [sh, sm] = startStr.split(':').map(Number);
                const nowSec = time();
                const d = new Date((nowSec + NTP_TIMEZONE_OFFSET_SECONDS) * 1000);
                d.setUTCHours(sh, sm, 0, 0);
                let startTs = Math.floor(d.getTime() / 1000) - NTP_TIMEZONE_OFFSET_SECONDS;
                if (startTs < nowSec && (nowSec - startTs) > 21600) startTs += 86400; 
                
                const dur = hours * SECONDS_PER_HOUR;
                t.sessionStartTimestamp = startTs; t.sessionEndTimestamp = startTs + dur; t.totalSeconds = dur; t.addedHours = hours; t.rate = getCurrentRate(startTs); t.finalBill = calculateBillForRange(startTs, startTs + dur);
                stateChanged = true; send(200, 'text/plain', 'OK');
                break;
            }
            case '/changeTable': {
                const id = parseInt(params.get('id'), 10); const newTable = params.get('newTable'); const t = findTimerById(id);
                if (t && ["V3", "Maxima", "V2"].includes(newTable) && !t.isRunning) { t.tableName = newTable; stateChanged = true; send(200, 'text/plain', 'OK'); } 
                else send(400, 'text/plain', 'Error');
                break;
            }
            case '/setCustomerName': {
                const id = parseInt(params.get('id'), 10); const name = params.get('name') || "Guest"; const t = findTimerById(id);
                if (t) { t.customerName = name; stateChanged = true; send(200, 'text/plain', 'OK'); } 
                else send(404, 'text/plain', 'Not found');
                break;
            }
            case '/broadcastChat': {
                const sender = params.get('sender') || 'System';
                const message = params.get('message') || '';
                
                if(message) {
                    broadcastEvent('CHAT_NEW', { sender, message });
                    send(200, 'text/plain', 'OK');
                } else {
                    send(400, 'text/plain', 'Missing message');
                }
                break;
            }
            default: send(404, 'text/plain', 'Not Found');
        }
    } catch (e) {
        console.error("API Error:", e);
        send(500, 'text/plain', 'Server Error');
    }
});

// --- STARTUP ---
function initializeDefaultState() {
    console.log("Initializing default state...");
    activeTimers = []; nextTimerId = 0;
    ["V3", "Maxima", "V2"].forEach(table => {
        activeTimers.push({ id: nextTimerId++, tableName: table, customerName: "Walk-in", totalSeconds: 0, addedHours: 0, isRunning: false, sessionStartTimestamp: 0, sessionEndTimestamp: 0, rate: getCurrentRate(time()), finalBill: 0, paymentMethod: "Cash", status: "Idle", projectedStartTime: 0, cashAmount: 0, gcashAmount: 0, isUnpaid: false });
    });
}

async function runTimerLoop() {
    try { await mainTimerLoop(); } catch (e) { console.error("Loop Error:", e); }
    setTimeout(runTimerLoop, 1000);
}

process.on('SIGINT', async () => {
    console.log('\nShutdown... saving backup.');
    await saveBackup();
    process.exit(0);
});

async function main() {
    console.log("--- Booting Cloud Billiards Timer Service ---");
    await fetchRatesFromPHP();
    const backup = await loadBackup();
    if (backup && backup.timers) {
        activeTimers = backup.timers;
        globalAutoStart = backup.autoStart !== undefined ? backup.autoStart : true;
        if (activeTimers.length > 0) nextTimerId = Math.max(...activeTimers.map(t => t.id)) + 1;
        console.log(`Restored. Next ID: ${nextTimerId}`);
    } else initializeDefaultState();
    
    runTimerLoop();
    setInterval(saveBackup, 10000);
    httpServer.listen(HTTP_PORT, () => console.log(`✅ HTTP API running on port ${HTTP_PORT}`));
    console.log(`✅ WebSocket running on port ${WS_PORT}`);
}

main();