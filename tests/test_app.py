def test_health(client):
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json == {"status": "ok"}

def test_home_has_no_login(client):
    response = client.get("/")
    assert response.status_code == 200
    body = response.get_data(as_text=True)
    assert "Войти" not in body
    assert "Регистрация" not in body

def test_rating_requires_device_token(client):
    response = client.post("/api/ratings/", json={"target_type":"reagent","target_id":"1","value":1})
    assert response.status_code == 400
