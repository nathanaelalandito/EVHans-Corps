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
String uniq = String.valueOf(System.currentTimeMillis())
String email = "drvflow.${uniq}@test.com"

WS.verifyResponseStatusCode(sendApi('POST', '/register', """{"name":"Driver Flow","email":"${email}","password":"Password123","nomor_telepon":"081234567890","alamat":"Jl. Uji","tanggal_lahir":"1997-01-01"}"""), 201)
String drvToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${email}","password":"Password123"}""").getResponseText()).token
String opsToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.operatorEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token

// Set PIN & Topup
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin', '{"pin":"482917","pin_confirmation":"482917"}', drvToken), 200)
def mId = slurper.parseText(sendApi('GET', '/topup/methods', null, drvToken).getResponseText()).data.methods[0].id
String ref = slurper.parseText(sendApi('POST', '/topup', """{"method":${mId},"amount":150000}""", drvToken).getResponseText()).data.reference
WS.verifyResponseStatusCode(sendApi('POST', "/topup/${ref}/simulate-pay", '{}', drvToken), 200)

// Cari station milik operator (station pertama yang ditugaskan ke ops.lapangan)
def opsStations = slurper.parseText(sendApi('GET', '/operator/stations', null, opsToken).getResponseText()).data
def stId = opsStations[0].id_location
def stDetail = slurper.parseText(sendApi('GET', "/stations/${stId}", null, drvToken).getResponseText()).data
def availPort = stDetail.chargers.collectMany { it.ports }.find { it.status_port == 'Available' }
assert availPort != null : 'Station operator harus punya port Available'

def connMap = ['CCS2':'ccs2', 'Type 2':'type_2', 'CHAdeMO':'chademo', 'GB/T':'gbt']
String connCode = connMap.get(availPort.tipe_konektor, 'ccs2')
def veh = slurper.parseText(sendApi('POST', '/vehicles', """{"merek":"Hyundai","model":"Kona","nomor_polisi":"B ${uniq.substring(uniq.length()-4)} EV","tipe_konektor":"${connCode}"}""", drvToken).getResponseText()).data

// 1. Start sesi -> Operator Stop (#30)
int soc = slurper.parseText(sendApi('POST', '/charging-sessions/prepare', """{"id_port":${availPort.id_port},"id_vehicle":${veh.id_vehicle},"latitude":${stDetail.latitude},"longitude":${stDetail.longitude}}""", drvToken).getResponseText()).data.soc_awal
int sid1 = slurper.parseText(sendApi('POST', '/charging-sessions/start', """{"id_port":${availPort.id_port},"id_vehicle":${veh.id_vehicle},"soc_awal":${soc},"target_kwh":1,"pin":"482917","latitude":${stDetail.latitude},"longitude":${stDetail.longitude}}""", drvToken).getResponseText()).data.id_session

WS.verifyResponseStatusCode(sendApi('POST', "/operator/sessions/${sid1}/stop", '{"alasan":"Pengujian operator stop sesi dari Katalon."}', opsToken, String.valueOf(stId)), 200)

// 2. Cek Notifikasi Driver (#35, #36) & Riwayat Pembayaran (#17, #44)
def notifRes = slurper.parseText(sendApi('GET', '/notifications', null, drvToken).getResponseText()).data
assert notifRes.size() >= 1 : 'Driver harus menerima notifikasi setelah sesi dihentikan'
def firstNotifId = notifRes[0].id_notifikasi
WS.verifyResponseStatusCode(sendApi('GET', '/notifications/unread-count', null, drvToken), 200)
WS.verifyResponseStatusCode(sendApi('PUT', "/notifications/${firstNotifId}/read", '{}', drvToken), 200)
WS.verifyResponseStatusCode(sendApi('PUT', '/notifications/read-all', '{}', drvToken), 200)

def payHist = slurper.parseText(sendApi('GET', '/payments/history', null, drvToken).getResponseText()).data
assert payHist.any { it.jenis_pembayaran == 'topup' } : 'Riwayat topup harus tampil'
assert payHist.any { it.jenis_pembayaran == 'charging' } : 'Riwayat charging harus tampil'

// 3. Start sesi ke-2 -> Interrupt Dibatalkan (#29)
int sid2 = slurper.parseText(sendApi('POST', '/charging-sessions/start', """{"id_port":${availPort.id_port},"id_vehicle":${veh.id_vehicle},"soc_awal":${soc},"target_kwh":1,"pin":"482917","latitude":${stDetail.latitude},"longitude":${stDetail.longitude}}""", drvToken).getResponseText()).data.id_session
WS.verifyResponseStatusCode(sendApi('POST', "/charging-sessions/${sid2}/interrupt", '{"status":"Dibatalkan","alasan":"Driver membatalkan sesi uji."}', drvToken), 200)
