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
String uniq = String.valueOf(System.currentTimeMillis())
String email = "drvprof.${uniq}@test.com"

WS.verifyResponseStatusCode(sendApi('POST', '/register', """{"name":"Driver Profil","email":"${email}","password":"Password123","nomor_telepon":"081234567890","alamat":"Jl. Awal","tanggal_lahir":"1996-05-05"}"""), 201)
String token = slurper.parseText(sendApi('POST', '/login', """{"email":"${email}","password":"Password123"}""").getResponseText()).token

// 1. Lihat & ubah profil Driver (#45, #46)
def profRes = sendApi('GET', '/driver/profile', null, token)
WS.verifyResponseStatusCode(profRes, 200)
assert slurper.parseText(profRes.getResponseText()).data.email == email

def updRes = sendApi('PUT', '/driver/profile', '{"nama_lengkap":"Driver Baru","nomor_telepon":"081299998888","alamat":"Jl. Baru No. 9"}', token)
WS.verifyResponseStatusCode(updRes, 200)
assert slurper.parseText(updRes.getResponseText()).data.nama_lengkap == 'Driver Baru'

// 2. Buat PIN (#41), Ubah PIN (#42), Reset PIN via password (#43)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin', '{"pin":"482917","pin_confirmation":"482917"}', token), 200)
WS.verifyResponseStatusCode(sendApi('PUT', '/wallet/pin', '{"pin_lama":"482917","pin_baru":"598263","pin_baru_confirmation":"598263"}', token), 200)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/verify', '{"pin":"598263"}', token), 200)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/reset', '{"password":"Password123","pin_baru":"713408","pin_baru_confirmation":"713408"}', token), 200)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/verify', '{"pin":"713408"}', token), 200)
