// Preserve PHP listing search: "protocol = https" → column search on munkiinfo_key
var munkiinfoProtocolFilter = function(colNumber, d){
    if (d.search.value.match(/^protocol = .+$/)) {
        d.columns[colNumber].search.value = d.search.value.replace(/.*= (.+)$/, '$1');
        d.search.value = '';
    }
}

// Match PHP listing: always fromNow() (no title; including 0 / NaN)
var formatMunkiinfoTimestamp = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        checkin = parseInt(col.html(), 10),
        date = new Date(checkin * 1000);
    col.html(moment(date).fromNow());
}
