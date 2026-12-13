// Pure helpers of the skill « Ma météo » (no Alexa SDK), tested with node --test.
const https = require('https');

// GET a JSON document; rejects on HTTP error, invalid JSON or after timeoutMs.
function fetchJson(url, timeoutMs = 6000, get = https.get) {
    return new Promise((resolve, reject) => {
        const req = get(url, (res) => {
            let body = '';
            res.setEncoding('utf8');
            res.on('data', (c) => { body += c; });
            res.on('end', () => {
                let data;
                try { data = JSON.parse(body); } catch (e) { return reject(new Error('Réponse illisible de Jeedom (HTTP ' + res.statusCode + ')')); }
                if (res.statusCode !== 200) return reject(new Error((data && data.error) || 'HTTP ' + res.statusCode));
                resolve(data);
            });
        });
        req.on('error', reject);
        req.setTimeout(timeoutMs, () => req.destroy(new Error('Jeedom ne répond pas')));
    });
}

// Escapes text for SSML.
function ssml(text) {
    return String(text || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

// Spoken answer for 'today' or 'tomorrow'.
function speechFor(data, which) {
    const text = data && data.speech && data.speech[which];
    if (!text) return which === 'tomorrow' ? 'Je n’ai pas encore la météo de demain.' : 'Je n’ai pas encore la météo du jour.';
    return ssml(text);
}

// Data source of the APL document: the card of the day, or tomorrow first in the day list.
function datasource(data, which) {
    const days = Array.isArray(data.days) ? data.days : [];
    const d1 = days[1];
    const now = which === 'tomorrow' && d1
        ? { emoji: d1.emoji, t: d1.tmax, label: d1.cond || '', range: d1.tmin + ' / ' + d1.tmax, wind: d1.rain || '' }
        : (data.now || {});
    return {
        meteo: {
            city: data.city || 'Ma météo',
            updated: data.updated ? 'Mis à jour à ' + data.updated : '',
            now,
            hours: Array.isArray(data.hours) ? data.hours : [],
            days: which === 'tomorrow' ? days.slice(1) : days,
            title: which === 'tomorrow' ? 'Demain' : 'Maintenant',
        },
    };
}

function supportsApl(requestEnvelope) {
    const dev = requestEnvelope && requestEnvelope.context && requestEnvelope.context.System && requestEnvelope.context.System.device;
    return !!(dev && dev.supportedInterfaces && dev.supportedInterfaces['Alexa.Presentation.APL']);
}

module.exports = { fetchJson, speechFor, datasource, supportsApl, ssml };
