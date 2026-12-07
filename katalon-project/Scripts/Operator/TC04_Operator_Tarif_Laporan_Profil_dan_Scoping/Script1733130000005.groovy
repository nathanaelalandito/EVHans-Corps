import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import groovy.json.JsonSlurper
import internal.GlobalVariable as GlobalVariable

def sendApi = { String method, String path, String jsonBody = null, String token = null, String stationId = null ->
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
    if (stationId) {
        headers.add(new TestObjectProperty('X-Station-Id', ConditionType.EQUALS, stationId))
    }
    req.setHttpHeaderProperties(headers)
    return WS.sendRequest(req)
}

def slurper = new JsonSlurper()
String token = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.operatorEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token
String stId = String.valueOf(slurper.parseText(sendApi('GET', '/operator/stations', null, token).getResponseText()).data[0].id_location)

// 1. Tarif (#22-#25): Lihat tarif, buat terjadwal (+10 hari), reschedule (+12 hari), batalkan
WS.verifyResponseStatusCode(sendApi('GET', '/operator/tarif', null, token, stId), 200)
String mulai1 = java.time.LocalDateTime.now().plusDays(10).format(java.time.format.DateTimeFormatter.ofPattern('yyyy-MM-dd HH:mm:ss'))
String akhir1 = java.time.LocalDateTime.now().plusDays(20).format(java.time.format.DateTimeFormatter.ofPattern('yyyy-MM-dd HH:mm:ss'))
def tRes = sendApi('POST', '/operator/tarif', """{"harga_per_kwh":2800,"biaya_minimum":5000,"biaya_parkir_flat":2000,"periode_mulai":"${mulai1}","periode_berakhir":"${akhir1}","alasan":"Tarif uji Katalon."}""", token, stId)
WS.verifyResponseStatusCode(tRes, 201)
int tarifId = slurper.parseText(tRes.getResponseText()).data.id_tarif

String mulai2 = java.time.LocalDateTime.now().plusDays(12).format(java.time.format.DateTimeFormatter.ofPattern('yyyy-MM-dd HH:mm:ss'))
WS.verifyResponseStatusCode(sendApi('PUT', "/operator/tarif/${tarifId}", """{"periode_mulai":"${mulai2}","periode_berakhir":"${akhir1}","alasan":"Reschedule uji Katalon."}""", token, stId), 200)
WS.verifyResponseStatusCode(sendApi('DELETE', "/operator/tarif/${tarifId}", '{"alasan":"Batalkan tarif uji Katalon."}', token, stId), 200)

// 2. Laporan Operasional & Filter Periode (#26, #27) + Notifikasi (#29)
WS.verifyResponseStatusCode(sendApi('GET', '/operator/reports', null, token, stId), 200)
WS.verifyResponseStatusCode(sendApi('GET', '/operator/notifications', null, token, stId), 200)

// 3. Profil Operator (#30, #31)
def profRes = sendApi('GET', '/operator/profile', null, token)
WS.verifyResponseStatusCode(profRes, 200)
String oldPhone = slurper.parseText(profRes.getResponseText()).data.profile.nomor_telepon ?: '081533445566'
WS.verifyResponseStatusCode(sendApi('PUT', '/operator/profile', """{"nomor_telepon":"${oldPhone}","alamat":"Jl. Dr. Angka No. 8, Purwokerto"}""", token), 200)

// 4. Scoping Station (#32): akses ke station lain yang bukan tugasnya harus ditolak
WS.verifyResponseStatusCode(sendApi('GET', '/operator/dashboard', null, token, '99999'), 403)
