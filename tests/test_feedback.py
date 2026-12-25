def test_device_can_rate_and_update_same_target(client):
    headers = {"X-Device-Token": "a" * 32}
    payload = {"target_type": "reagent", "target_id": "42", "value": 1}
    first = client.post("/api/ratings/", json=payload, headers=headers)
    second = client.post("/api/ratings/", json={**payload, "value": -1}, headers=headers)
    assert first.status_code == 201
    assert second.status_code == 200
    assert second.json["status"] == "updated"


def test_invalid_device_token_is_rejected(client):
    response = client.post("/api/ratings/", json={
        "target_type": "reagent", "target_id": "42", "value": 1
    }, headers={"X-Device-Token": "not-a-token"})
    assert response.status_code == 400
