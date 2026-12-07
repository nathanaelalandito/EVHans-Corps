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

// 1. Tanpa token -> semua endpoint sensitif wajib 401
['/vehicles', '/wallet', '/driver/profile', '/operator/dashboard', '/operations/audit-logs'].each { ep ->
    WS.verifyResponseStatusCode(sendApi('GET', ep), 401)
}

// 2. Uji Role Injection pada /register (mengirim peran=admin harus tetap dibuat sebagai driver)
String uniq = String.valueOf(System.currentTimeMillis())
String hackerEmail = "roleinject.${uniq}@test.com"
def regRes = sendApi('POST', '/register', """{"name":"Role Test","email":"${hackerEmail}","password":"Password123","nomor_telepon":"081234567891","alamat":"Jl. Uji","tanggal_lahir":"1998-02-02","peran":"admin","status_akun":"Aktif"}""")
WS.verifyResponseStatusCode(regRes, 201)
def regJson = slurper.parseText(regRes.getResponseText())
assert regJson.user.peran == 'driver' : 'Registrasi publik TIDAK BOLEH mengizinkan peran=admin!'

// Login Driver A (Budi) & Driver B (baru)
String drvAToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.driverEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token
String drvBToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${hackerEmail}","password":"Password123"}""").getResponseText()).token

// 3. IDOR Test: Driver B membuat kendaraan, Driver A mencoba edit & hapus kendaraan Driver B -> wajib 404
def vB = slurper.parseText(sendApi('POST', '/vehicles', """{"merek":"Tesla","model":"Model 3","nomor_polisi":"B ${uniq.substring(uniq.length()-4)} TS","tipe_konektor":"ccs2"}""", drvBToken).getResponseText()).data
int vBId = vB.id_vehicle

WS.verifyResponseStatusCode(sendApi('PUT', "/vehicles/${vBId}", '{"merek":"Hacked","model":"X","nomor_polisi":"B 9999 XX","tipe_konektor":"ccs2"}', drvAToken), 404)
WS.verifyResponseStatusCode(sendApi('DELETE', "/vehicles/${vBId}", null, drvAToken), 404)

// Bersihkan kendaraan Driver B
WS.verifyResponseStatusCode(sendApi('DELETE', "/vehicles/${vBId}", null, drvBToken), 200)

// 4. Privilege Escalation: Driver mencoba endpoint Operator & Admin -> wajib 403
['/operator/dashboard', '/operator/chargers', '/operations/dashboard', '/operations/drivers', '/operations/config'].each { ep ->
    WS.verifyResponseStatusCode(sendApi('GET', ep, null, drvAToken), 403)
}

// 5. Operator mencoba endpoint khusus Admin -> wajib 403
String opsToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.operatorEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token
['/operations/payment-methods', '/operations/drivers'].each { ep ->
    WS.verifyResponseStatusCode(sendApi('GET', ep, null, opsToken), 403)
}
