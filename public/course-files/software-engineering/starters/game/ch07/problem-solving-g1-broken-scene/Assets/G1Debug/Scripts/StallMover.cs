using UnityEngine;

// Ayuk's movement script for the test stall.
// Ayuk: "Copied it from a tutorial. It worked on my PC."
public class StallMover : MonoBehaviour
{
    public float speed = 5f;

    private void Update()
    {
        float x = Input.GetAxis("Horizontal");
        float y = Input.GetAxis("Vertical");
        transform.position += new Vector3(x, y, 0f) * speed;
    }
}
