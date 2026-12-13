// Alexa skill « Ma météo »: reads the bulletin of the Jeedom plugin meteoville and shows a card on Echo Show.
// "Alexa, ouvre ma météo" (today), "Alexa, demande à ma météo pour demain".
const Alexa = require('ask-sdk-core');
const weather = require('./weather');
const document = require('./apl/meteo.json');

let config = {};
try {
    config = require('./config');
} catch (e) {
    config = {};
}

async function answer(handlerInput, which) {
    const rb = handlerInput.responseBuilder;
    if (!config.url) {
        return rb.speak('La skill n’est pas configurée : il manque l’adresse de Jeedom dans config point js.').getResponse();
    }
    let data;
    try {
        data = await weather.fetchJson(config.url);
    } catch (e) {
        console.log('Jeedom: ' + e.message);
        return rb.speak('Je n’arrive pas à joindre Jeedom. ' + weather.ssml(e.message)).getResponse();
    }
    rb.speak(weather.speechFor(data, which));
    if (weather.supportsApl(handlerInput.requestEnvelope)) {
        rb.addDirective({
            type: 'Alexa.Presentation.APL.RenderDocument',
            token: 'meteo',
            document,
            datasources: weather.datasource(data, which),
        });
    }
    return rb.withShouldEndSession(true).getResponse();
}

const LaunchHandler = {
    canHandle: (h) => Alexa.getRequestType(h.requestEnvelope) === 'LaunchRequest',
    handle: (h) => answer(h, 'today'),
};

const TodayHandler = {
    canHandle: (h) => Alexa.getRequestType(h.requestEnvelope) === 'IntentRequest' && Alexa.getIntentName(h.requestEnvelope) === 'TodayIntent',
    handle: (h) => answer(h, 'today'),
};

const TomorrowHandler = {
    canHandle: (h) => Alexa.getRequestType(h.requestEnvelope) === 'IntentRequest' && Alexa.getIntentName(h.requestEnvelope) === 'TomorrowIntent',
    handle: (h) => answer(h, 'tomorrow'),
};

const HelpHandler = {
    canHandle: (h) => Alexa.getRequestType(h.requestEnvelope) === 'IntentRequest'
        && ['AMAZON.HelpIntent', 'AMAZON.FallbackIntent'].includes(Alexa.getIntentName(h.requestEnvelope)),
    handle: (h) => h.responseBuilder
        .speak('Dites : aujourd’hui, ou demain.')
        .reprompt('Aujourd’hui ou demain ?')
        .getResponse(),
};

const StopHandler = {
    canHandle: (h) => Alexa.getRequestType(h.requestEnvelope) === 'IntentRequest'
        && ['AMAZON.CancelIntent', 'AMAZON.StopIntent', 'AMAZON.NavigateHomeIntent'].includes(Alexa.getIntentName(h.requestEnvelope)),
    handle: (h) => h.responseBuilder.withShouldEndSession(true).getResponse(),
};

const SessionEndedHandler = {
    canHandle: (h) => Alexa.getRequestType(h.requestEnvelope) === 'SessionEndedRequest',
    handle: (h) => h.responseBuilder.getResponse(),
};

const ErrorHandler = {
    canHandle: () => true,
    handle: (h, error) => {
        console.log('Error: ' + (error && error.stack));
        return h.responseBuilder.speak('Désolé, la météo n’est pas disponible.').getResponse();
    },
};

exports.handler = Alexa.SkillBuilders.custom()
    .addRequestHandlers(LaunchHandler, TodayHandler, TomorrowHandler, HelpHandler, StopHandler, SessionEndedHandler)
    .addErrorHandlers(ErrorHandler)
    .lambda();
