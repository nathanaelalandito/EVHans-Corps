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
String token = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.driverEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token

// 1. SQL Injection & Filter Negatif/Invalid pada pencarian station
def sqliRes = sendApi('GET', "/stations?q=' OR 1=1 --&min_power=-99&max_tariff=abc", null, token)
WS.verifyResponseStatusCode(sqliRes, 200)
def sqliData = slurper.parseText(sqliRes.getResponseText()).data
assert sqliData.size() == 0 : 'Input SQL injection pada q tidak boleh mengembalikan seluruh station!'

// 2. Normalisasi & Duplikasi Plat Nomor Kendaraan (spasi & huruf kecil)
String uniq4 = String.valueOf(System.currentTimeMillis())
uniq4 = uniq4.substring(uniq4.length() - 4)
def v1 = sendApi('POST', '/vehicles', """{"merek":"BYD","model":"Atto 3","nomor_polisi":"  b ${uniq4}   fz ","tipe_konektor":"ccs2"}""", token)
WS.verifyResponseStatusCode(v1, 201)
def v1Data = slurper.parseText(v1.getResponseText()).data
assert v1Data.nomor_polisi == "B ${uniq4} FZ" : 'Nomor polisi harus dinormalisasi menjadi huruf besar & spasi rapi'

// Duplikat tanpa spasi harus ditolak 422!
WS.verifyResponseStatusCode(sendApi('POST', '/vehicles', """{"merek":"BYD","model":"Seal","nomor_polisi":"b${uniq4}fz","tipe_konektor":"ccs2"}""", token), 422)

// Format plat ngawur & konektor invalid -> 422
WS.verifyResponseStatusCode(sendApi('POST', '/vehicles', '{"merek":"X","model":"Y","nomor_polisi":"INVALID-123!","tipe_konektor":"ccs2"}', token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/vehicles', '{"merek":"X","model":"Y","nomor_polisi":"B 7777 XY","tipe_konektor":"superplug"}', token), 422)

// Hapus kendaraan uji
WS.verifyResponseStatusCode(sendApi('DELETE', "/vehicles/${v1Data.id_vehicle}", null, token), 200)

// 3. Batas nominal Top Up (di bawah 10.000 & di atas 5.000.000 harus 422)
def methods = slurper.parseText(sendApi('GET', '/topup/methods', null, token).getResponseText()).data.methods
def mId = methods[0].id
WS.verifyResponseStatusCode(sendApi('POST', '/topup', """{"method":${mId},"amount":9999}""", token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/topup', """{"method":${mId},"amount":5000001}""", token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/topup', '{"method":999999,"amount":50000}', token), 422)
