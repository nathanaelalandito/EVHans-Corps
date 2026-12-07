import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import groovy.json.JsonSlurper
import internal.GlobalVariable as GlobalVariable

def sendApi = { String method, String path, String jsonBody = null, String token = null ->
    RequestObject req = new RequestObject(path)
    req.setRestUrl(GlobalVariable.apiUrl + path)
    req.setRestRequestMethod(method)
    def headers = [new TestObjectProperty('Accept', ConditionType.EQUALS, 'application/json')]
    if (jsonBody != null) {
        headers.add(new TestObjectProperty('Content-Type', ConditionType.EQUALS, 'application/json'))
        req.setBodyContent(new HttpTextBodyContent(jsonBody, 'UTF-8', 'application/json'))
    }
    if (token) {
        headers.add(new TestObjectProperty('Authorization', ConditionType.EQUALS, "Bearer ${token}"))
    }
    req.setHttpHeaderProperties(headers)
    return WS.sendRequest(req)
}

def slurper = new JsonSlurper()
String admToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.adminEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token
String uniq = String.valueOf(System.currentTimeMillis()).substring(7)

// 1. Buat station baru (#3) -> otomatis Nonaktif dengan kode_station SPKLU-xxxx
def stRes = sendApi('POST', '/operations/stations', """{"nama_lokasi":"SPKLU Uji Katalon ${uniq}","alamat":"Jl. Katalon No. ${uniq}","latitude":-7.7956,"longitude":110.3695,"jam_buka":"06:00","jam_tutup":"22:00","status_loc":"Nonaktif"}""", admToken)
WS.verifyResponseStatusCode(stRes, 201)
def st = slurper.parseText(stRes.getResponseText()).data
int stId = st.id_location
assert st.kode_station.startsWith('SPKLU-')

// 2. Uji aktifkan tanpa operator (#4) -> wajib 422, dan tanpa alasan (#5) -> wajib 422
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/stations/${stId}", '{"status_loc":"Aktif","alasan":"Aktifkan tanpa operator."}', admToken), 422)
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/stations/${stId}", '{"nama_lokasi":"Ubah Tanpa Alasan"}', admToken), 422)

// 3. Assign operator (#7), lalu aktifkan & ubah nama station (#6)
def dash = slurper.parseText(sendApi('GET', '/operations/dashboard', null, admToken).getResponseText()).data
String activeOpId = dash.operators.find { it.status_akun == 'Aktif' }.id_user
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/stations/${stId}/operators", """{"id_operators":["${activeOpId}"]}""", admToken), 200)
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/stations/${stId}", """{"nama_lokasi":"SPKLU Katalon Aktif ${uniq}","status_loc":"Aktif","alasan":"Aktivasi setelah operator ditugaskan."}""", admToken), 200)

// 4. Tambah Charger (#8) & Port auto-increment (#9)
def chgRes = sendApi('POST', "/operations/stations/${stId}/chargers", """{"kode_perangkat":"ADM${uniq}","merek_model":"Delta 50kW","kap_tot_kw":50,"alasan":"Tambah charger admin."}""", admToken)
WS.verifyResponseStatusCode(chgRes, 201)
int chgId = slurper.parseText(chgRes.getResponseText()).data.id_charger

def p1 = slurper.parseText(sendApi('POST', "/operations/chargers/${chgId}/ports", '{"tipe_konektor":"ccs2","tipe_charging":"DC","daya_maks_kw":50,"alasan":"Port pertama."}', admToken).getResponseText()).data
def p2 = slurper.parseText(sendApi('POST', "/operations/chargers/${chgId}/ports", '{"tipe_konektor":"type_2","tipe_charging":"AC","daya_maks_kw":22,"alasan":"Port kedua."}', admToken).getResponseText()).data
assert p1.nomor_port != p2.nomor_port : 'Nomor port harus auto-increment berbeda'

// 5. Atur, reschedule, & batalkan tarif terjadwal (#11, #12)
String eff1 = java.time.LocalDateTime.now().plusDays(5).format(java.time.format.DateTimeFormatter.ofPattern('yyyy-MM-dd HH:mm:ss'))
String eff2 = java.time.LocalDateTime.now().plusDays(7).format(java.time.format.DateTimeFormatter.ofPattern('yyyy-MM-dd HH:mm:ss'))
def tarRes = sendApi('POST', "/operations/stations/${stId}/tarifs", """{"harga_per_kwh":2500,"biaya_minimum":5000,"biaya_parkir_flat":2000,"effective_at":"${eff1}","alasan":"Tarif awal station."}""", admToken)
WS.verifyResponseStatusCode(tarRes, 201)
int tarId = slurper.parseText(tarRes.getResponseText()).data.id_tarif
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/tarifs/${tarId}", """{"harga_per_kwh":2700,"biaya_minimum":5000,"biaya_parkir_flat":2000,"effective_at":"${eff2}"}""", admToken), 200)
WS.verifyResponseStatusCode(sendApi('DELETE', "/operations/tarifs/${tarId}", null, admToken), 200)

// Nonaktifkan station uji agar tidak mengotori daftar driver
WS.verifyResponseStatusCode(sendApi('PUT', "/operations/stations/${stId}", '{"status_loc":"Nonaktif","alasan":"Pembersihan station uji Katalon."}', admToken), 200)
