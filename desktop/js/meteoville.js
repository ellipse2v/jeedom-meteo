/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/* global meteovillePresets */

var meteovilleBulletinCmdId = null

function meteovilleCountry(id) {
  return (meteovillePresets || []).find(function (c) { return c.id === id }) || null
}

function meteovilleFillCountries() {
  var sel = $('#sel_meteovilleCountry')
  sel.find('option:not([value=""])').remove()
  ;(meteovillePresets || []).forEach(function (c) {
    sel.append($('<option>').val(c.id).text(c.name))
  })
}

function meteovilleFillCities(countryId, cityId) {
  var country = meteovilleCountry(countryId)
  var sel = $('#sel_meteovilleCity').empty()
  $('.meteoville-preset').toggle(!!country)
  $('.meteoville-coord').prop('readonly', !!country)
  if (!country) return
  country.cities.forEach(function (c) {
    sel.append($('<option>').val(c.id).text(c.name))
  })
  sel.val(cityId && country.cities.some(function (c) { return c.id === cityId }) ? cityId : country.cities[0].id)
}

function meteovilleApplyCity() {
  var country = meteovilleCountry($('#sel_meteovilleCountry').val())
  if (!country) return
  var city = country.cities.find(function (c) { return c.id === $('#sel_meteovilleCity').val() })
  if (!city) return
  var conf = function (key) { return $('.eqLogicAttr[data-l1key=configuration][data-l2key=' + key + ']') }
  conf('city_name').val(city.name)
  conf('lat').val(city.lat)
  conf('lon').val(city.lon)
  conf('elevation').val(city.elevation != null ? city.elevation : '')
  var name = $('.eqLogicAttr[data-l1key=name]')
  if (name.val() === '') name.val('Météo ' + city.name)
}

meteovilleFillCountries()

$('#sel_meteovilleCountry').on('change', function () {
  meteovilleFillCities($(this).val(), null)
  meteovilleApplyCity()
})

$('#sel_meteovilleCity').on('change', meteovilleApplyCity)

$('#bt_meteovilleSelectSendCmd').on('click', function () {
  jeedom.cmd.getSelectModal({ cmd: { type: 'action', subType: 'message' } }, function (result) {
    var input = $('.eqLogicAttr[data-l1key=configuration][data-l2key=send_cmd]')
    var current = input.val().trim()
    input.val(current === '' ? result.human : current + ' && ' + result.human)
  })
})

$('#bt_meteovillePreview').on('click', function () {
  var pre = $('#pre_meteovilleBulletin')
  if (!meteovilleBulletinCmdId) {
    pre.text('{{Sauvegardez l\'équipement pour calculer le bulletin.}}').show()
    return
  }
  jeedom.cmd.execute({
    id: meteovilleBulletinCmdId,
    cache: 0,
    error: function (error) {
      pre.text(error.message).show()
    },
    success: function (value) {
      pre.text(value || '{{Pas encore de bulletin : vérifiez le log du plugin.}}').show()
    }
  })
})

// Called by the core after the equipment values are set: the city list depends on the country.
function printEqLogic(_eqLogic) {
  var conf = _eqLogic.configuration || {}
  meteovilleFillCities(conf.country || '', conf.city || null)
  meteovilleBulletinCmdId = null
  ;(_eqLogic.cmd || []).forEach(function (c) {
    if (c.logicalId === 'bulletin') meteovilleBulletinCmdId = c.id
  })
  $('#pre_meteovilleBulletin').hide().text('')
}

function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<span class="cmdAttr" data-l1key="logicalId" style="display:none;"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  if (init(_cmd.type) === 'info') {
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized"/>{{Historiser}}</label> '
  }
  if (init(_cmd.subType) === 'numeric') {
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-left:5px;">'
  }
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>'
  tr += '</td>'
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure" title="{{Configuration avancée}}"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var row = $('#table_cmd tbody tr').last()
  row.setValues(_cmd, '.cmdAttr')
  jeedom.cmd.changeType(row, init(_cmd.subType))
  row.find('.cmdAttr[data-l1key=type],.cmdAttr[data-l1key=subType]').prop('disabled', true)
}
